<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use App\Enums\UsState;
use Illuminate\Support\Facades\Http;

/**
 * U.S. counties from the Census Bureau's TIGERweb boundaries: which county a point is in, and a
 * county's bounding box, so the map can tell whether a view covers a screened area.
 */
class CountyLookup
{
    /**
     * The county containing a point, or null over water or outside the United States.
     *
     * @return array{name: string, state: string, state_fips: string, county_fips: string}|null
     */
    public function at(float $latitude, float $longitude, string $url): ?array
    {
        $features = Http::timeout(30)
            ->get($url, [
                'geometry' => "{$longitude},{$latitude}",
                'geometryType' => 'esriGeometryPoint',
                'inSR' => '4326',
                'spatialRel' => 'esriSpatialRelIntersects',
                'outFields' => 'BASENAME,STATE,COUNTY',
                'returnGeometry' => 'false',
                'f' => 'json',
            ])
            ->throw()
            ->json('features');

        $county = is_array($features) ? ($features[0]['attributes'] ?? null) : null;

        if (! is_array($county)) {
            return null;
        }

        $stateFips = (string) ($county['STATE'] ?? '');
        $countyFips = (string) ($county['COUNTY'] ?? '');
        $state = UsState::fromFips($stateFips);

        // Territories have no state here, and the codes go into a query, so only digits pass.
        if ($state === null || preg_match('/^\d{3}$/', $countyFips) !== 1 || ! is_string($county['BASENAME'] ?? null)) {
            return null;
        }

        return ['name' => $county['BASENAME'], 'state' => $state->value, 'state_fips' => $stateFips, 'county_fips' => $countyFips];
    }

    /**
     * @return array{south: float, west: float, north: float, east: float}
     */
    public function bounds(string $stateFips, string $countyFips, string $url): array
    {
        // Both codes are digits: from configuration, or checked when looked up.
        $extent = Http::timeout(30)
            ->get($url, [
                'where' => "STATE='{$stateFips}' AND COUNTY='{$countyFips}'",
                'returnExtentOnly' => 'true',
                'outSR' => '4326',
                'f' => 'json',
            ])
            ->throw()
            ->json('extent');

        if (! is_array($extent) || ! is_numeric($extent['ymin'] ?? null) || ! is_numeric($extent['xmax'] ?? null)) {
            throw new DatasetUnreadable("TIGERweb has no outline for county {$stateFips}{$countyFips}.");
        }

        return [
            'south' => (float) $extent['ymin'],
            'west' => (float) $extent['xmin'],
            'north' => (float) $extent['ymax'],
            'east' => (float) $extent['xmax'],
        ];
    }
}
