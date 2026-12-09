<?php

use App\Enums\AnalysisStatus;
use App\Jobs\ScreenCounty;
use App\Models\ScreenedArea;
use App\Models\ScreeningRun;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

/** TIGERweb answering a point query with Wayne County, or with nothing over water. */
function fakeCountyAt(?array $county = ['BASENAME' => 'Wayne', 'STATE' => '26', 'COUNTY' => '163']): void
{
    Http::preventStrayRequests();
    Http::fake(['tigerweb.geo.census.gov/*' => Http::response(['features' => $county === null ? [] : [['attributes' => $county]]])]);
}

test('admins screen the county at a point on the map', function () {
    Queue::fake();
    fakeCountyAt();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('screenings.store'), ['latitude' => 42.33, 'longitude' => -83.05])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(ScreeningRun::sole())
        ->county_name->toBe('Wayne')
        ->county_fips->toBe('163')
        ->state->value->toBe('MI')
        ->status->toBe(AnalysisStatus::Queued)
        ->requested_by->toBe($admin->id)
        ->area()->toBe(['name' => 'Wayne', 'state' => 'MI', 'state_fips' => '26', 'county_fips' => '163', 'ppp_county' => 'Wayne']);

    Queue::assertPushed(ScreenCounty::class, 1);

    // A county already being screened isn't screened twice.
    $this->post(route('screenings.store'), ['latitude' => 42.30, 'longitude' => -83.10]);

    expect(ScreeningRun::count())->toBe(1);
    Queue::assertPushed(ScreenCounty::class, 1);
});

test('a screened county can be screened again by its codes', function () {
    Queue::fake();
    ScreenedArea::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('screenings.store'), ['state' => 'MI', 'county_fips' => '099'])
        ->assertSessionHasNoErrors();

    expect(ScreeningRun::sole()->county_name)->toBe('Macomb');

    $this->post(route('screenings.store'), ['state' => 'MI', 'county_fips' => '163'])
        ->assertSessionHasErrors('latitude');
});

test('a point with no U.S. county is refused', function () {
    Queue::fake();
    fakeCountyAt(null);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('screenings.store'), ['latitude' => 42.45, 'longitude' => -82.75])
        ->assertSessionHasErrors(['latitude' => "There's no U.S. county there."]);

    expect(ScreeningRun::count())->toBe(0);
});

test('only admins screen counties', function () {
    Queue::fake();

    $this->actingAs(User::factory()->contributor()->create())
        ->post(route('screenings.store'), ['latitude' => 42.33, 'longitude' => -83.05])
        ->assertForbidden();

    Queue::assertNothingPushed();
});

test('everyone sees screenings in progress; only admins see recent failures', function () {
    ScreeningRun::factory()->create(['status' => AnalysisStatus::Running, 'stage' => 'Reading PPP loans', 'progress' => 42]);
    ScreeningRun::factory()->create(['county_name' => 'Wayne', 'county_fips' => '163', 'status' => AnalysisStatus::Failed, 'error' => 'SBA is down.', 'finished_at' => now()]);
    ScreeningRun::factory()->create(['county_name' => 'Oakland', 'county_fips' => '125', 'status' => AnalysisStatus::Completed, 'finished_at' => now()]);
    $view = ['south' => 42.44, 'west' => -83.11, 'north' => 42.9, 'east' => -82.7];

    $this->actingAs(User::factory()->create())
        ->getJson(route('map.businesses', $view))
        ->assertJsonCount(1, 'runs')
        ->assertJsonPath('runs.0.progress', 42);

    // What pages poll while a run is going: the runs alone.
    $this->getJson(route('screenings.index'))
        ->assertOk()
        ->assertJsonCount(1, 'runs')
        ->assertJsonPath('runs.0.stage', 'Reading PPP loans');

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('reference-sources.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('runs', 2)
            ->where('runs.0.error', 'SBA is down.')
            ->where('can.screen', true));
});
