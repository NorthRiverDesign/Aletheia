<?php

use App\Enums\AnalysisStatus;
use App\Enums\BusinessOrigin;
use App\Enums\LinkKind;
use App\Enums\LinkOrigin;
use App\Jobs\RunDeepDive;
use App\Models\Business;
use App\Models\BusinessLink;
use App\Models\DeepDive;
use App\Models\User;
use App\Services\Analysis\AnalysisFailed;
use App\Services\Analysis\BusinessResearcher;
use App\Services\Analysis\DeepDiveResult;
use App\Services\Analysis\LinkData;
use App\Services\Analysis\References;
use App\Services\Businesses\BusinessConnections;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function fakeResearcher(DeepDiveResult|AnalysisFailed $outcome): object
{
    $researcher = new class($outcome) implements BusinessResearcher
    {
        public ?Business $business = null;

        /** @var list<BusinessLink> */
        public array $known = [];

        /** @var list<string> */
        public array $neighbors = [];

        public function __construct(private DeepDiveResult|AnalysisFailed $outcome) {}

        public function research(Business $business, array $known, array $neighbors, References $references): DeepDiveResult
        {
            $this->business = $business;
            $this->known = $known;
            $this->neighbors = $neighbors;

            if ($this->outcome instanceof AnalysisFailed) {
                throw $this->outcome;
            }

            return $this->outcome;
        }
    };

    app()->instance(BusinessResearcher::class, $researcher);

    return $researcher;
}

function researchLink(LinkKind $kind, array $input): LinkData
{
    return LinkData::fromArray($kind, ['source_url' => 'https://cofs.lara.state.mi.us/', ...$input]);
}

test('only admins start a deep dive', function (Closure $user) {
    Queue::fake();
    $business = Business::factory()->create();

    $this->actingAs($user())
        ->post(route('businesses.deep-dives.store', $business))
        ->assertForbidden();

    Queue::assertNothingPushed();
})->with([
    'member' => [fn () => User::factory()->create()],
    'contributor' => [fn () => User::factory()->contributor()->create()],
]);

test('admins queue a deep dive, and one running or recently finished is not queued twice', function () {
    Queue::fake();
    $business = Business::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('businesses.deep-dives.store', $business))->assertRedirect();

    $deepDive = DeepDive::sole();
    expect($deepDive)->status->toBe(AnalysisStatus::Queued)->requested_by->toBe($admin->id);
    Queue::assertPushed(RunDeepDive::class, 1);

    $this->post(route('businesses.deep-dives.store', $business));
    $deepDive->update(['status' => AnalysisStatus::Completed, 'completed_at' => now()->subHours(2)]);
    $this->post(route('businesses.deep-dives.store', $business));

    expect(DeepDive::count())->toBe(1);
    Queue::assertPushed(RunDeepDive::class, 1);

    // After the cooldown it can run again.
    $deepDive->update(['completed_at' => now()->subHours(DeepDive::cooldownHours() + 1)]);
    $this->post(route('businesses.deep-dives.store', $business));

    expect(DeepDive::count())->toBe(2);
});

test('a completed deep dive stores its findings as links, leaving reviewed ones alone', function () {
    $business = Business::factory()->create(['name' => 'NORTHSIDE LOGISTICS LLC', 'address' => '1 MAIN ST', 'zip5' => '48226']);
    Business::factory()->create(['name' => 'NEIGHBOR LLC', 'address' => '1 Main Street', 'zip5' => '48226']);
    $verified = BusinessLink::factory()->for($business)->verified()->create(['name' => 'Jane Roe', 'role' => 'President']);
    $stale = BusinessLink::factory()->for($business)->create(['name' => 'John Doe', 'role' => 'Manager', 'detail' => 'Old']);
    $deepDive = DeepDive::factory()->queued()->for($business)->create();

    $researcher = fakeResearcher(new DeepDiveResult(
        summary: 'A trucking broker formed in 2021.',
        riskScore: 55,
        links: array_values(array_filter([
            researchLink(LinkKind::Person, ['name' => 'Jane Roe', 'role' => 'Registered agent']),
            researchLink(LinkKind::Person, ['name' => 'John Doe', 'role' => 'Member', 'detail' => 'Annual report 2023']),
            researchLink(LinkKind::Organization, ['name' => 'Eastside Freight Inc.', 'role' => 'Shares registered agent', 'street' => '9 Dock Rd', 'city' => 'Warren', 'state' => 'mi', 'zip' => '48092-1234']),
            // The business itself and its own address add nothing.
            researchLink(LinkKind::Organization, ['name' => 'Northside Logistics, L.L.C.']),
            researchLink(LinkKind::Address, ['street' => '1 Main Street', 'city' => 'Detroit', 'state' => 'MI', 'zip' => '48226']),
            researchLink(LinkKind::Address, ['street' => '500 Griswold St Ste 2', 'city' => 'Detroit', 'state' => 'MI', 'zip' => '48226', 'role' => 'Mailing address']),
        ])),
        concerns: [['title' => 'Formed weeks before its first award', 'detail' => 'Formed in May; awarded in June.', 'url' => null]],
        model: 'grok-4.3',
        usage: ['input_tokens' => 900, 'cost_usd' => 0.12],
    ));

    RunDeepDive::dispatchSync($deepDive);

    expect($deepDive->refresh())
        ->status->toBe(AnalysisStatus::Completed)
        ->summary->toBe('A trucking broker formed in 2021.')
        ->risk_score->toBe(55)
        ->concerns->toHaveCount(1)
        ->model->toBe('grok-4.3');

    expect($researcher->known)->toHaveCount(2)
        ->and($researcher->neighbors)->toBe(['NEIGHBOR LLC']);

    expect($verified->refresh()->role)->toBe('President')
        ->and($stale->refresh())->role->toBe('Member')->detail->toBe('Annual report 2023')->deep_dive_id->toBe($deepDive->id);

    $organization = BusinessLink::where('kind', LinkKind::Organization)->sole();
    expect($organization)
        ->name->toBe('Eastside Freight Inc.')
        ->match_key->toBe('EASTSIDE FREIGHT')
        ->street->toBe('9 Dock Rd')
        ->zip5->toBe('48092')
        ->origin->toBe(LinkOrigin::Research)
        ->verified_at->toBeNull();

    expect(BusinessLink::where('kind', LinkKind::Address)->sole())
        ->name->toBe('500 Griswold St Ste 2, Detroit, MI 48226')
        ->match_key->toBe('500 GRISWOLD ST # 2|48226');
});

test('a failed deep dive records the reason', function () {
    $deepDive = DeepDive::factory()->queued()->create();
    fakeResearcher(new AnalysisFailed('xAI rejected the credentials.'));

    RunDeepDive::dispatchSync($deepDive);

    expect($deepDive->refresh())->status->toBe(AnalysisStatus::Failed)->error->toBe('xAI rejected the credentials.');
});

test('research is unsourced or unnamed is dropped, and duplicates keep their first entry', function () {
    $result = DeepDiveResult::fromToolInput([
        'summary' => ' Summary. ',
        'risk_score' => 140,
        'people' => [
            ['name' => 'Jane Roe', 'role' => 'Owner', 'detail' => '', 'source_url' => 'https://example.gov/a'],
            ['name' => 'JANE ROE', 'role' => 'Agent', 'detail' => '', 'source_url' => 'https://example.gov/b'],
            ['name' => 'No Source', 'role' => '', 'detail' => '', 'source_url' => ''],
            ['name' => '', 'role' => 'Owner', 'detail' => '', 'source_url' => 'https://example.gov/c'],
        ],
        'organizations' => 'not a list',
        'addresses' => [['street' => '', 'city' => 'Detroit', 'state' => 'MI', 'zip' => '', 'role' => '', 'detail' => '', 'source_url' => 'https://example.gov/d']],
        'concerns' => [['title' => '', 'detail' => 'No title'], ['title' => 'Real', 'detail' => 'Detail', 'url' => 'javascript:alert(1)']],
    ], 'grok-4.3');

    expect($result->summary)->toBe('Summary.')
        ->and($result->riskScore)->toBe(100)
        ->and($result->links)->toHaveCount(1)
        ->and($result->links[0])->name->toBe('Jane Roe')->role->toBe('Owner')
        ->and($result->concerns)->toBe([['title' => 'Real', 'detail' => 'Detail', 'url' => null]]);
});

test('businesses connect through a shared person, an organization named, or an address', function () {
    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();
    $business = Business::factory()->create(['name' => 'NORTHSIDE LOGISTICS']);
    $sharesAgent = Business::factory()->create(['name' => 'EASTSIDE FREIGHT']);
    $named = Business::factory()->create(['name' => 'WESTSIDE HOLDINGS']);
    $atMailing = Business::factory()->create(['name' => 'MAILBOX TENANT', 'address' => '500 GRISWOLD ST STE 2', 'zip5' => '48226']);
    $unrelated = Business::factory()->create();

    BusinessLink::factory()->for($business)->verified()->create(['name' => 'Jane Roe', 'role' => 'Registered agent']);
    BusinessLink::factory()->for($sharesAgent)->verified()->create(['name' => 'JANE ROE', 'role' => 'President']);
    BusinessLink::factory()->for($business)->organization('Westside Holdings LLC')->create();
    BusinessLink::factory()->for($business)->verified()->create(['kind' => LinkKind::Address, 'name' => '500 Griswold St Ste 2, Detroit, MI 48226', 'match_key' => BusinessLink::matchKey(LinkKind::Address, '500 Griswold St Ste 2', '48226'), 'role' => 'Mailing address']);
    BusinessLink::factory()->for($unrelated)->verified()->create(['name' => 'Someone Else']);

    $connections = app(BusinessConnections::class);
    $forAdmin = collect($connections->linked($business, $admin))->keyBy('id');

    expect($forAdmin->keys()->sort()->values()->all())->toBe(collect([$sharesAgent->id, $named->id, $atMailing->id])->sort()->values()->all())
        ->and($forAdmin[$sharesAgent->id]['reasons'])->toBe(['Both list JANE ROE: here (Registered agent), there (President)'])
        ->and($forAdmin[$named->id]['reasons'])->toBe(['Named here (Parent company)'])
        ->and($forAdmin[$atMailing->id]['reasons'][0])->toStartWith("Located at this business's 500 Griswold");

    // The tie to Westside is unverified research, so members don't see it.
    expect(collect($connections->linked($business, $member))->pluck('id')->sort()->values()->all())
        ->toBe(collect([$sharesAgent->id, $atMailing->id])->sort()->values()->all());

    // The other side sees the same tie.
    expect(collect($connections->linked($named, $admin))->sole()['reasons'])->toBe(['Lists this business (Parent company)']);
});

test('members see verified links but not the research itself', function () {
    $business = Business::factory()->create();
    BusinessLink::factory()->for($business)->verified()->create(['name' => 'Jane Roe']);
    BusinessLink::factory()->for($business)->create(['name' => 'Unchecked Person']);
    DeepDive::factory()->for($business)->create(['summary' => 'AI summary']);

    $this->actingAs(User::factory()->create())
        ->get(route('businesses.show', $business))
        ->assertInertia(fn (Assert $page) => $page
            ->has('links', 1)
            ->where('links.0.name', 'Jane Roe')
            ->where('deepDive', null)
            ->where('can.research', false));

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('businesses.show', $business))
        ->assertInertia(fn (Assert $page) => $page
            ->has('links', 2)
            ->where('deepDive.summary', 'AI summary')
            ->where('can.research', true));
});

test('reviewers verify and remove links; others cannot', function () {
    $link = BusinessLink::factory()->create();

    $this->actingAs(User::factory()->contributor()->create())->patch(route('business-links.verify', $link))->assertForbidden();
    $this->delete(route('business-links.destroy', $link))->assertForbidden();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->patch(route('business-links.verify', $link))->assertRedirect();
    expect($link->refresh())->verified_at->not->toBeNull()->verified_by->toBe($admin->id);

    $this->delete(route('business-links.destroy', $link))->assertRedirect();
    expect(BusinessLink::count())->toBe(0);
});

test('contributors record a sourced connection; members cannot', function () {
    $business = Business::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('businesses.links.store', $business), ['kind' => 'person', 'name' => 'Jane Roe', 'source_url' => 'https://example.gov'])
        ->assertForbidden();

    $this->actingAs(User::factory()->contributor()->create())
        ->post(route('businesses.links.store', $business), ['kind' => 'person', 'name' => 'Jane Roe'])
        ->assertSessionHasErrors('source_url');

    $this->post(route('businesses.links.store', $business), ['kind' => 'address', 'street' => '9 Dock Rd', 'city' => 'Warren', 'state' => 'MI', 'zip5' => '48092', 'role' => 'Warehouse', 'source_url' => 'https://example.gov/permit'])
        ->assertRedirect();

    expect(BusinessLink::sole())
        ->kind->toBe(LinkKind::Address)
        ->name->toBe('9 Dock Rd, Warren, MI 48092')
        ->origin->toBe(LinkOrigin::Member)
        ->verified_at->toBeNull();
});

test('contributors and admins track an organization research named as a business of its own', function () {
    fakeGeocoder('-83.01,42.49');
    $business = Business::factory()->create(['name' => 'NORTHSIDE LOGISTICS']);
    $link = BusinessLink::factory()->for($business)->organization('Eastside Freight Inc.')->create(['street' => '9 Dock Rd', 'city' => 'Warren', 'state' => 'MI', 'zip5' => '48092']);

    $this->actingAs(User::factory()->create())->post(route('business-links.track', $link))->assertForbidden();

    // Unverified research is hidden from contributors, and tracking it would publish it.
    $this->actingAs(User::factory()->contributor()->create())->post(route('business-links.track', $link))->assertForbidden();
    expect(Business::count())->toBe(1);

    $this->actingAs(User::factory()->admin()->create())->post(route('business-links.track', $link))->assertRedirect();

    $tracked = Business::where('origin', BusinessOrigin::Research)->sole();
    expect($tracked)
        ->name->toBe('Eastside Freight Inc.')
        ->address->toBe('9 Dock Rd')
        ->latitude->toBe(42.49)
        ->notes->toBe('Named by NORTHSIDE LOGISTICS as Parent company.');

    // Now held, the two connect.
    expect(collect(app(BusinessConnections::class)->linked($business, User::factory()->admin()->create()))->pluck('id')->all())->toBe([$tracked->id]);
});

test('contributors track verified organizations', function () {
    fakeGeocoder();
    $link = BusinessLink::factory()->organization('Eastside Freight Inc.')->verified()->create(['street' => '9 Dock Rd', 'state' => 'MI']);

    $this->actingAs(User::factory()->contributor()->create())->post(route('business-links.track', $link))->assertRedirect();

    expect(Business::where('origin', BusinessOrigin::Research)->count())->toBe(1);
});

test('contributors cannot rewrite what research found or a reviewer verified', function () {
    $business = Business::factory()->create();
    $research = BusinessLink::factory()->for($business)->create(['name' => 'Jane Roe', 'role' => 'Registered agent']);
    $verified = BusinessLink::factory()->for($business)->verified()->create(['name' => 'John Doe', 'role' => 'President']);
    $contributor = User::factory()->contributor()->create();

    foreach (['Jane Roe', 'John Doe'] as $name) {
        $this->actingAs($contributor)
            ->post(route('businesses.links.store', $business), ['kind' => 'person', 'name' => $name, 'role' => 'Owner', 'source_url' => 'https://example.gov/other'])
            ->assertRedirect();
    }

    expect($research->refresh())->role->toBe('Registered agent')->origin->toBe(LinkOrigin::Research)
        ->and($verified->refresh())->role->toBe('President')->verified_at->not->toBeNull();

    // A reviewer recording it corrects and verifies it.
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)
        ->post(route('businesses.links.store', $business), ['kind' => 'person', 'name' => 'Jane Roe', 'role' => 'Owner', 'source_url' => 'https://example.gov/other']);

    expect($research->refresh())->role->toBe('Owner')->verified_by->toBe($admin->id);
});
