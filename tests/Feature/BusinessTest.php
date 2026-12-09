<?php

use App\Enums\AnalysisStatus;
use App\Enums\ProposalStatus;
use App\Enums\ScreeningRule;
use App\Enums\TargetType;
use App\Enums\UsState;
use App\Jobs\RunAnalysis;
use App\Models\Analysis;
use App\Models\Business;
use App\Models\Finding;
use App\Models\ScreenedArea;
use App\Models\Target;
use App\Models\User;
use App\Models\Vector;
use Database\Seeders\VectorCatalogSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/** Macomb County, roughly. */
const MACOMB_VIEW = ['south' => 42.44, 'west' => -83.11, 'north' => 42.9, 'east' => -82.7];

test('the map gets the flagged businesses in view, and whether the view was screened', function () {
    ScreenedArea::factory()->create();
    $inView = Business::factory()->at(42.6, -82.9)->create(['name' => 'CAFE BISTRO LLC']);
    Business::factory()->at(42.31, -83.05)->create();
    Business::factory()->unplaced()->create();
    Business::factory()->at(42.61, -82.91)->create(['flags' => [], 'flag_count' => 0, 'target_id' => Target::factory()->create()->id]);

    $this->actingAs(User::factory()->create())
        ->getJson(route('map.businesses', MACOMB_VIEW))
        ->assertOk()
        ->assertJsonCount(1, 'businesses')
        ->assertJsonPath('businesses.0.id', $inView->id)
        ->assertJsonPath('businesses.0.flags.0.rule', ScreeningRule::PppOverPayrollCap->value)
        ->assertJsonPath('businesses.0.flags.0.facts.0', fn (string $fact) => str_contains($fact, '$90,000 per job against a limit of $31,250'))
        ->assertJsonPath('businesses.0.ppp_cents', 9_000_000)
        ->assertJsonPath('truncated', false)
        ->assertJsonPath('covered', true)
        ->assertJsonPath('areas.0.name', 'Macomb');

    $this->getJson(route('map.businesses', ['south' => 44.9, 'west' => -93.3, 'north' => 45.0, 'east' => -93.2]))
        ->assertOk()
        ->assertJsonPath('businesses', [])
        ->assertJsonPath('covered', false);
});

test('business pins need a valid view and a signed-in member', function () {
    $this->getJson(route('map.businesses', MACOMB_VIEW))->assertUnauthorized();

    $this->actingAs(User::factory()->create())
        ->getJson(route('map.businesses', [...MACOMB_VIEW, 'north' => 40]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('north');
});

test('members see a business profile with its connections but not its leads', function () {
    Http::preventStrayRequests();
    Http::fake(['api.usaspending.gov/*' => Http::response(['results' => []])]);
    $business = Business::factory()->create(['name' => 'CAFE BISTRO LLC', 'address' => '100 HALL RD']);
    $neighbor = Business::factory()->create(['address_key' => $business->address_key]);
    Finding::factory()->create(['entities' => ['Cafe Bistro, LLC']]);

    $this->actingAs(User::factory()->create())
        ->get(route('businesses.show', $business))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('businesses/Show')
            ->where('business.name', 'CAFE BISTRO LLC')
            ->has('business.records.ppp', 1)
            ->where('connections.same_address', [['id' => $neighbor->id, 'name' => $neighbor->name, 'rules' => ['ppp_over_payroll_cap'], 'origin' => 'screening']])
            ->where('leads', null)
            ->where('can.investigate', false)
            ->where('awards', null));
});

test('reviewers see open leads that name the business', function () {
    Http::preventStrayRequests();
    Http::fake(['api.usaspending.gov/*' => Http::response(['results' => []])]);
    $business = Business::factory()->create(['name' => 'CAFE BISTRO LLC']);
    $naming = Finding::factory()->create(['entities' => ['Mayor Example', 'Cafe Bistro, LLC'], 'risk_score' => 80]);
    Finding::factory()->create(['entities' => ['Cafe Bistro, LLC'], 'status' => 'dismissed']);
    Finding::factory()->create(['entities' => ['Someone Else Inc']]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('businesses.show', $business))
        ->assertInertia(fn (Assert $page) => $page
            ->where('leads.target', [])
            ->has('leads.mentions', 1)
            ->where('leads.mentions.0.id', $naming->id));
});

test('for contributors, federal awards to the same name load after the page, and a failed lookup is tried again', function () {
    Http::preventStrayRequests();
    $business = Business::factory()->create(['name' => 'CAFE BISTRO LLC']);
    Http::fakeSequence('api.usaspending.gov/*')
        ->push('Service unavailable', 503)
        ->push(['results' => [
            ['recipient_id' => 'r-1-C', 'name' => 'CAFE BISTRO, L.L.C.', 'amount' => 1500.25],
            ['recipient_id' => 'r-2-C', 'name' => 'CAFE BISTRO HOLDINGS LLC', 'amount' => 9000],
        ]])
        ->push(['results' => []]);
    $member = User::factory()->contributor()->create();

    $this->actingAs($member)
        ->get(route('businesses.show', $business))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('awards', ['status' => 'failed', 'awards' => []])));

    $this->actingAs($member)
        ->get(route('businesses.show', $business))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('awards.status', 'loaded')
            ->where('awards.awards', [['recipient_id' => 'r-1-C', 'name' => 'CAFE BISTRO, L.L.C.', 'kind' => 'contracts', 'amount_cents' => 150_025]])));

    Http::assertSent(fn ($request) => $request['filters']['recipient_search_text'] === ['CAFE BISTRO']);
});

test('investigating as a reviewer makes an active target and queues the vector the flags point to', function () {
    Queue::fake();
    $this->seed(VectorCatalogSeeder::class);
    $business = Business::factory()->create(['name' => 'CAFE BISTRO LLC', 'city' => 'CLINTON TOWNSHIP']);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('businesses.investigate', $business))
        ->assertRedirect(route('targets.show', $business->fresh()->target_id));

    $target = Target::sole();
    expect($target)
        ->name->toBe('CAFE BISTRO LLC')
        ->type->toBe(TargetType::Organization)
        ->state->toBe(UsState::Michigan)
        ->region->toBe('Clinton Township')
        ->status->toBe(ProposalStatus::Active)
        ->latitude->toBe($business->latitude)
        ->and($target->description)->toContain('Flagged by public-record screening')->toContain('$90,000 per job')
        ->and(Analysis::sole())
        ->target_id->toBe($target->id)
        ->status->toBe(AnalysisStatus::Queued)
        ->and(Analysis::sole()->vector->title)->toBe(ScreeningRule::PppOverPayrollCap->vectorTitle());

    Queue::assertPushed(RunAnalysis::class, 1);

    // Investigating again opens the same target and doesn't queue the same search twice.
    $this->actingAs($admin)->post(route('businesses.investigate', $business))->assertRedirect(route('targets.show', $target));

    expect(Target::count())->toBe(1)->and(Analysis::count())->toBe(1);
});

test('contributors can propose a flagged business as a target, without starting analyses', function () {
    Queue::fake();
    $this->seed(VectorCatalogSeeder::class);
    $business = Business::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('businesses.investigate', $business))
        ->assertForbidden();

    $this->actingAs(User::factory()->contributor()->create())
        ->post(route('businesses.investigate', $business))
        ->assertRedirect();

    expect(Target::sole()->status)->toBe(ProposalStatus::Proposed)
        ->and($business->fresh()->target_id)->toBe(Target::sole()->id)
        ->and(Analysis::count())->toBe(0);
});

test('every screening rule points to a vector in the catalog', function (ScreeningRule $rule) {
    expect(array_column(VectorCatalogSeeder::vectors(), 'title'))->toContain($rule->vectorTitle());
})->with(ScreeningRule::cases());

test('investigating queues nothing when the flagged vector is not active', function () {
    Queue::fake();
    Vector::factory()->proposed()->create(['title' => ScreeningRule::PppOverPayrollCap->vectorTitle()]);
    $business = Business::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('businesses.investigate', $business))
        ->assertRedirect();

    expect(Target::count())->toBe(1)->and(Analysis::count())->toBe(0);
});

test('members upvote flagged businesses, and a second click takes the vote back', function () {
    $business = Business::factory()->at(42.6, -82.9)->create();
    $member = User::factory()->create();

    $this->actingAs($member)
        ->postJson(route('businesses.vote', $business))
        ->assertOk()
        ->assertExactJson(['votes_count' => 1, 'has_voted' => true]);

    $this->getJson(route('map.businesses', MACOMB_VIEW))
        ->assertJsonPath('businesses.0.votes_count', 1)
        ->assertJsonPath('businesses.0.has_voted', true);

    $this->postJson(route('businesses.vote', $business))
        ->assertExactJson(['votes_count' => 0, 'has_voted' => false]);

    expect($business->fresh()->votes_count)->toBe(0);
});

test('the overview lists the flagged businesses members most want checked', function () {
    $wanted = Business::factory()->create(['votes_count' => 3]);
    Business::factory()->create(['votes_count' => 0]);
    Business::factory()->create(['votes_count' => 5, 'target_id' => Target::factory()->create()->id]);

    $this->actingAs(User::factory()->create())
        ->get(route('map'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->has('overview.wantedBusinesses', 1)
            ->where('overview.wantedBusinesses.0.id', $wanted->id)));
});
