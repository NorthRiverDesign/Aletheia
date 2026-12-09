<?php

use App\Models\User;
use App\Services\ZipLookupFailed;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();

    $this->actingAs(User::factory()->create());
});

function censusZipAreas(array $features): array
{
    return ['displayFieldName' => 'BASENAME', 'features' => $features];
}

test('a ZIP code is located at its census point and remembered', function () {
    Http::fake(['tigerweb.geo.census.gov/*' => Http::response(censusZipAreas([
        ['attributes' => ['INTPTLAT' => '+42.6036106', 'INTPTLON' => '-082.9412830']],
    ]))]);

    foreach ([1, 2] as $visit) {
        $this->getJson(route('map.zip', '48038'))
            ->assertOk()
            ->assertExactJson(['latitude' => 42.6036106, 'longitude' => -82.941283]);
    }

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request['where'] === "ZCTA5='48038'");
});

test('a ZIP code the census has no area for is not found, and not remembered', function () {
    Http::fake(['tigerweb.geo.census.gov/*' => Http::response(censusZipAreas([]))]);

    $this->getJson(route('map.zip', '00000'))->assertNotFound();
    $this->getJson(route('map.zip', '00000'))->assertNotFound();

    Http::assertSentCount(2);
});

test('a census service error is not mistaken for an unknown ZIP code', function () {
    Http::fake(['tigerweb.geo.census.gov/*' => Http::response(
        ['error' => ['code' => 400, 'message' => 'Failed to execute query.', 'details' => []]],
    )]);

    $this->withoutExceptionHandling();

    $this->getJson(route('map.zip', '48038'));
})->throws(ZipLookupFailed::class, 'Failed to execute query.');

test('only five-digit ZIP codes are looked up', function () {
    $this->getJson('/map/zip/4803')->assertNotFound();
    $this->getJson('/map/zip/48038-1234')->assertNotFound();

    Http::assertNothingSent();
});
