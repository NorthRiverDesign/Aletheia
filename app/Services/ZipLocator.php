<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * Finds where a ZIP code is, from the Census Bureau's ZIP Code Tabulation Areas.
 */
class ZipLocator
{
    private const ENDPOINT = 'https://tigerweb.geo.census.gov/arcgis/rest/services/TIGERweb/PUMA_TAD_TAZ_UGA_ZCTA/MapServer/7/query';

    /** The areas are redrawn once a decade, so a month-old answer is still right. */
    private const CACHE_DAYS = 30;

    /**
     * The point the Census places inside the ZIP code's area, or null when it has no area for it,
     * as with PO-box-only and retired ZIP codes.
     *
     * @return array{latitude: float, longitude: float}|null
     */
    public function locate(string $zip): ?array
    {
        // The code goes into the service's query, so nothing but five digits may reach it.
        if (preg_match('/^\d{5}$/', $zip) !== 1) {
            throw new InvalidArgumentException("Not a five-digit ZIP code: {$zip}");
        }

        $key = "zip-center:{$zip}";
        $cached = Cache::get($key);

        if ($cached !== null) {
            return $cached;
        }

        $body = Http::timeout(8)
            ->get(self::ENDPOINT, [
                'where' => "ZCTA5='{$zip}'",
                'outFields' => 'INTPTLAT,INTPTLON',
                'returnGeometry' => 'false',
                'f' => 'json',
            ])
            ->throw()
            ->json();

        // The service reports its own errors with a 200 status.
        if (! is_array($body) || ! is_array($body['features'] ?? null)) {
            throw new ZipLookupFailed($body['error']['message'] ?? 'The Census ZIP code service sent an unexpected response.');
        }

        $area = $body['features'][0]['attributes'] ?? null;

        if ($area === null) {
            return null;
        }

        $center = [
            'latitude' => (float) $area['INTPTLAT'],
            'longitude' => (float) $area['INTPTLON'],
        ];

        Cache::put($key, $center, now()->addDays(self::CACHE_DAYS));

        return $center;
    }
}
