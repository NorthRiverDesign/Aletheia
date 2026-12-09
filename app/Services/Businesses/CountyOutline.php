<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use Illuminate\Support\Facades\Http;

/**
 * A county's bounding box from the Census Bureau's TIGERweb boundaries, so the map can tell
 * whether a view covers a screened area.
 */
class CountyOutline
{
    /**
     * @return array{south: float, west: float, north: float, east: float}
     */
    public function bounds(string $stateFips, string $countyFips, string $url): array
    {
        // Both codes are digits from configuration, never user input.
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
