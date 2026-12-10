<?php

use App\Enums\BusinessOrigin;
use App\Enums\ScreeningRule;
use App\Jobs\RunDeepDive;
use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

function newBusiness(array $overrides = []): array
{
    return [
        'name' => 'Northside Logistics LLC',
        'address' => '1 Main St Ste 200',
        'city' => 'Detroit',
        'state' => 'MI',
        'zip5' => '48226',
        'notes' => 'Won three city contracts in its first year.',
        ...$overrides,
    ];
}

test('members browse every business, filtered by search, pattern and origin', function () {
    $flagged = Business::factory()->create(['name' => 'ALPHA CAFE LLC']);
    $added = Business::factory()->create(['name' => 'BETA BUILDERS', 'origin' => BusinessOrigin::Member, 'flags' => [], 'flag_count' => 0]);
    $shared = Business::factory()->create(['name' => 'GAMMA HOLDINGS', 'flags' => [['rule' => ScreeningRule::SharedBorrowerAddress->value, 'count' => 6, 'others' => []]]]);

    $this->actingAs(User::factory()->create())
        ->get(route('businesses.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('businesses/Index')
            ->has('businesses.data', 3)
            ->where('can.create', false));

    $this->get(route('businesses.index', ['search' => 'beta']))
        ->assertInertia(fn (Assert $page) => $page->has('businesses.data', 1)->where('businesses.data.0.id', $added->id));

    $this->get(route('businesses.index', ['rule' => ScreeningRule::SharedBorrowerAddress->value]))
        ->assertInertia(fn (Assert $page) => $page->has('businesses.data', 1)->where('businesses.data.0.id', $shared->id));

    $this->get(route('businesses.index', ['origin' => BusinessOrigin::Screening->value]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('businesses.data', 2)
            ->where('businesses.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$flagged->id, $shared->id])->sort()->values()->all()));
});

test('contributors add a business, placed on the map from its address', function () {
    fakeGeocoder();
    $contributor = User::factory()->contributor()->create();

    $response = $this->actingAs($contributor)->post(route('businesses.store'), newBusiness());

    $business = Business::sole();
    $response->assertRedirect(route('businesses.show', $business));

    expect($business)
        ->origin->toBe(BusinessOrigin::Member)
        ->added_by->toBe($contributor->id)
        ->flags->toBe([])
        ->rules->toBe([])
        ->screened_at->toBeNull()
        ->county_fips->toBeNull()
        ->latitude->toBe(42.3314)
        ->longitude->toBe(-83.0458)
        ->notes->toBe('Won three city contracts in its first year.');

    // Unflagged, but members added it, so it is on the map and can be upvoted.
    $this->getJson(route('map.businesses', ['south' => 42.2, 'west' => -83.2, 'north' => 42.5, 'east' => -82.9]))
        ->assertJsonPath('businesses.0.id', $business->id)
        ->assertJsonPath('businesses.0.origin.value', 'member');
    $this->postJson(route('businesses.vote', $business))->assertOk()->assertJsonPath('votes_count', 1);
});

test('adding a business already held opens it instead of adding it twice', function () {
    fakeGeocoder();
    $held = Business::factory()->create(['name' => 'NORTHSIDE LOGISTICS, L.L.C.', 'address' => '1 MAIN STREET SUITE 200', 'zip5' => '48226']);

    $this->actingAs(User::factory()->contributor()->create())
        ->post(route('businesses.store'), newBusiness())
        ->assertRedirect(route('businesses.show', $held));

    expect(Business::count())->toBe(1);
    Http::assertNothingSent();
});

test('a business is still added when its address cannot be placed', function () {
    Http::preventStrayRequests();
    Http::fake(['geocoding.geo.census.gov/*' => Http::response('Service unavailable', 503)]);

    $this->actingAs(User::factory()->contributor()->create())
        ->post(route('businesses.store'), newBusiness())
        ->assertRedirect();

    expect(Business::sole())->latitude->toBeNull()->longitude->toBeNull();
});

test('admins can start a deep dive as they add a business; contributors cannot', function () {
    fakeGeocoder();
    Queue::fake();

    $this->actingAs(User::factory()->contributor()->create())->post(route('businesses.store'), newBusiness(['deep_dive' => true]));
    Queue::assertNothingPushed();

    $this->actingAs(User::factory()->admin()->create())->post(route('businesses.store'), newBusiness(['name' => 'Southside Freight Inc', 'deep_dive' => true]));
    Queue::assertPushed(RunDeepDive::class, fn (RunDeepDive $job) => $job->deepDive->business->name === 'Southside Freight Inc');
});

test('members cannot add businesses, and what is added is validated', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('businesses.store'), newBusiness())
        ->assertForbidden();

    $this->actingAs(User::factory()->contributor()->create())
        ->post(route('businesses.store'), newBusiness(['address' => '', 'state' => 'ZZ', 'zip5' => '4822']))
        ->assertSessionHasErrors(['address', 'state', 'zip5']);

    expect(Business::count())->toBe(0);
});

test('an address with several candidates is placed only where one shares its ZIP code', function () {
    $candidates = fn (array $zips) => ['result' => ['addressMatches' => array_map(fn (string $zip, int $i): array => [
        'coordinates' => ['x' => -83.0 - $i, 'y' => 42.3 + $i], 'addressComponents' => ['zip' => $zip],
    ], $zips, array_keys($zips))]];

    Http::preventStrayRequests();
    Http::fakeSequence('geocoding.geo.census.gov/*')
        ->push($candidates(['48229', '48226']))
        ->push($candidates(['48229', '48201']));

    $this->actingAs(User::factory()->contributor()->create())->post(route('businesses.store'), newBusiness());
    $this->post(route('businesses.store'), newBusiness(['name' => 'Second Logistics LLC']));

    expect(Business::where('name', 'Northside Logistics LLC')->sole())->latitude->toBe(43.3)->longitude->toBe(-84.0)
        ->and(Business::where('name', 'Second Logistics LLC')->sole())->latitude->toBeNull();
});
