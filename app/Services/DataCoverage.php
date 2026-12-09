<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AnalysisStatus;
use App\Enums\BusinessOrigin;
use App\Enums\Dataset;
use App\Models\Business;
use App\Models\BusinessLink;
use App\Models\DeepDive;
use App\Models\ScreenedArea;

/**
 * What each integrated dataset has contributed to Aletheia's records, and which counties are
 * configured for screening.
 */
class DataCoverage
{
    /**
     * @return list<array{key: string, label: string, publisher: string, use: string, url: string|null, stats: list<array{label: string, value: int}>}>
     */
    public function datasets(): array
    {
        $stats = [
            Dataset::Ppp->value => [
                ['label' => 'counties screened', 'value' => ScreenedArea::query()->count()],
                ['label' => 'businesses checked', 'value' => (int) ScreenedArea::query()->sum('businesses_checked')],
                ['label' => 'flagged', 'value' => Business::query()->flagged()->count()],
            ],
            Dataset::UsaSpending->value => [
                ['label' => 'businesses with federal awards on record', 'value' => Business::query()->whereJsonLength('records->federal', '>', 0)->count()],
            ],
            Dataset::Census->value => [
                ['label' => 'businesses on the map', 'value' => Business::query()->whereNotNull('latitude')->count()],
                ['label' => 'without a map point', 'value' => Business::query()->whereNull('latitude')->count()],
            ],
            Dataset::Research->value => [
                ['label' => 'deep dives completed', 'value' => DeepDive::query()->where('status', AnalysisStatus::Completed)->count()],
                ['label' => 'people, organizations and addresses found', 'value' => BusinessLink::query()->count()],
                ['label' => 'businesses tracked from research', 'value' => Business::query()->where('origin', BusinessOrigin::Research)->count()],
            ],
        ];

        return array_map(fn (Dataset $dataset): array => [
            'key' => $dataset->value,
            'label' => $dataset->label(),
            'publisher' => $dataset->publisher(),
            'use' => $dataset->use(),
            'url' => $dataset->url(),
            'stats' => $stats[$dataset->value],
        ], Dataset::cases());
    }

    /**
     * The counties configured for screening and every county screened, with when each was last
     * screened.
     *
     * @return list<array{key: string, name: string, state: string, county_fips: string, screened_at: string|null, businesses_checked: int|null, flagged: int|null}>
     */
    public function areas(): array
    {
        $screened = ScreenedArea::query()->orderBy('name')->get()->keyBy(fn (ScreenedArea $area): string => $area->state->value.'|'.$area->county_fips);
        $areas = [];

        foreach (config()->array('businesses.areas') as $area) {
            $areas[$area['state'].'|'.$area['county_fips']] = ['name' => $area['name'], 'state' => $area['state'], 'county_fips' => $area['county_fips']];
        }

        foreach ($screened as $key => $area) {
            $areas[$key] ??= ['name' => $area->name, 'state' => $area->state->value, 'county_fips' => $area->county_fips];
        }

        $rows = [];

        foreach ($areas as $key => $area) {
            $done = $screened->get($key);

            $rows[] = [
                'key' => $key,
                ...$area,
                'screened_at' => $done?->screened_at->toIso8601String(),
                'businesses_checked' => $done?->businesses_checked,
                'flagged' => $done?->flagged,
            ];
        }

        return $rows;
    }
}
