<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use App\Enums\UsState;
use App\Models\Business;
use App\Models\ScreenedArea;
use App\Models\Vote;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Screens one county's businesses against the fraud-vector rules. The public datasets are read
 * as streams and folded into one record per business in memory; only businesses that match a rule
 * are stored, and everything else is dropped when the run ends.
 *
 * @phpstan-import-type Candidate from ScreeningRules
 * @phpstan-import-type Flag from ScreeningRules
 */
class BusinessScreen
{
    private PppLoanSource $loans;

    private UsaSpendingSource $awards;

    private CensusGeocoder $geocoder;

    private CountyOutline $outline;

    public function __construct(PppLoanSource $loans, UsaSpendingSource $awards, CensusGeocoder $geocoder, CountyOutline $outline)
    {
        $this->loans = $loans;
        $this->awards = $awards;
        $this->geocoder = $geocoder;
        $this->outline = $outline;
    }

    /**
     * @param  array{name: string, state: string, state_fips: string, county_fips: string, ppp_county: string}  $area
     * @param  list<string>  $files  Local PPP files to read instead of downloading SBA's.
     * @return array{checked: int, flagged: int, placed: int, unplaced: int, removed: int, kept: int, borrowers_elsewhere: int}
     */
    public function run(array $area, array $files = []): array
    {
        $now = CarbonImmutable::now();
        $candidates = [];
        $borrowersElsewhere = 0;

        foreach ($this->loans->loans($area, $files ?: config('businesses.ppp.files'), config('businesses.ppp.individual_types')) as $row) {
            $borrowersElsewhere += $row['borrower_state'] !== $area['state'] ? 1 : 0;
            [$key, $candidate] = $this->find($candidates, $row['name'], $row['address'], $row['city'], $row['zip5']);
            $candidate['ppp'][] = $row['loan'];
            $candidates[$key] = $candidate;
        }

        foreach ($this->awards->recipients($area, $now, config()->integer('businesses.usaspending.years'), config('businesses.usaspending.url')) as $row) {
            [$key, $candidate] = $this->find($candidates, $row['name'], $row['address'], $row['city'], $row['zip5']);
            $candidate['federal'][] = $row['federal'];
            $candidates[$key] = $candidate;
        }

        $flagged = ScreeningRules::screen($candidates);
        $points = $this->points($area, array_intersect_key($candidates, $flagged));
        $bounds = $this->outline->bounds($area['state_fips'], $area['county_fips'], config('businesses.county_outline_url'));

        [$removed, $kept] = DB::transaction(function () use ($area, $candidates, $flagged, $points, $bounds, $now): array {
            $saved = [];

            foreach ($flagged as $key => $flags) {
                $candidate = $candidates[$key];

                $saved[] = Business::updateOrCreate(
                    ['name_key' => $candidate['name_key'], 'address_key' => $candidate['address_key']],
                    [
                        'name' => $candidate['name'],
                        'address' => $candidate['address'],
                        'city' => $candidate['city'],
                        'state' => $area['state'],
                        'zip5' => $candidate['zip5'],
                        'county_fips' => $area['county_fips'],
                        'latitude' => $points[$key]['latitude'] ?? null,
                        'longitude' => $points[$key]['longitude'] ?? null,
                        'records' => ['ppp' => $candidate['ppp'], 'federal' => $candidate['federal']],
                        'flags' => $flags,
                        'flag_count' => count($flags),
                        'screened_at' => $now,
                    ],
                )->id;
            }

            return $this->clearStale($area, $saved, $bounds, count($candidates), count($flagged), $now);
        });

        return [
            'checked' => count($candidates),
            'flagged' => count($flagged),
            'placed' => count(array_filter($points)),
            'unplaced' => count($flagged) - count(array_filter($points)),
            'removed' => $removed,
            'kept' => $kept,
            'borrowers_elsewhere' => $borrowersElsewhere,
        ];
    }

    /**
     * The in-memory record for a business and its key, new on first sight. Records of the same name
     * at the same address are one business, whichever dataset they come from.
     *
     * @param  array<string, Candidate>  $candidates
     * @return array{0: string, 1: Candidate}
     */
    private function find(array $candidates, string $name, string $address, string $city, string $zip5): array
    {
        $nameKey = RecordKeys::name($name);
        $addressKey = RecordKeys::address($address, $zip5);
        $key = $nameKey.'@'.$addressKey;

        return [$key, $candidates[$key] ?? [
            'name' => $name,
            'name_key' => $nameKey,
            'address' => $address,
            'city' => $city !== '' ? $city : null,
            'zip5' => $zip5 !== '' ? $zip5 : null,
            'address_key' => $addressKey,
            'ppp' => [],
            'federal' => [],
        ]];
    }

    /**
     * Map points for the flagged businesses. Ones already placed by an earlier run keep their
     * point, so only new addresses go to the geocoder.
     *
     * @param  array{state: string, county_fips: string}  $area
     * @param  array<string, Candidate>  $flagged
     * @return array<string, array{latitude: float, longitude: float}|null>
     */
    private function points(array $area, array $flagged): array
    {
        $known = Business::query()
            ->where('state', $area['state'])
            ->whereNotNull('latitude')
            ->get(['name_key', 'address_key', 'latitude', 'longitude'])
            ->mapWithKeys(fn (Business $business): array => [
                $business->name_key.'@'.$business->address_key => ['latitude' => (float) $business->latitude, 'longitude' => (float) $business->longitude],
            ])
            ->all();

        $points = array_map(fn (): ?array => null, $flagged);
        $lookups = [];
        $ids = [];

        foreach ($flagged as $key => $candidate) {
            if (isset($known[$key])) {
                $points[$key] = $known[$key];
            } elseif (trim($candidate['address']) !== '') {
                $id = 'b'.count($ids);
                $ids[$id] = $key;
                $lookups[$id] = ['street' => $candidate['address'], 'city' => $candidate['city'], 'state' => $area['state'], 'zip5' => $candidate['zip5']];
            }
        }

        if ($lookups !== []) {
            foreach ($this->geocoder->locate($lookups, config('businesses.geocoder_url')) as $id => $point) {
                $points[$ids[$id]] = $point;
            }
        }

        return $points;
    }

    /**
     * Drop the area's businesses that no longer match. One that became a target keeps its record
     * for the investigation, with its flags cleared so it leaves the map.
     *
     * @param  array{name: string, state: string, county_fips: string}  $area
     * @param  list<int>  $saved
     * @param  array{south: float, west: float, north: float, east: float}  $bounds
     * @return array{0: int, 1: int} How many were removed, and how many promoted ones were kept.
     */
    private function clearStale(array $area, array $saved, array $bounds, int $checked, int $flagged, CarbonImmutable $now): array
    {
        $stale = Business::query()
            ->where('state', $area['state'])
            ->where('county_fips', $area['county_fips'])
            ->whereNotIn('id', $saved);

        $kept = (clone $stale)->whereNotNull('target_id')->update(['flags' => '[]', 'flag_count' => 0]);

        // Votes have no foreign key to cascade through, so they go with the business.
        $dropped = (clone $stale)->whereNull('target_id')->pluck('id');
        Vote::query()->where('votable_type', (new Business)->getMorphClass())->whereIn('votable_id', $dropped)->delete();
        $removed = Business::query()->whereKey($dropped)->delete();

        ScreenedArea::updateOrCreate(
            ['state' => UsState::from($area['state']), 'county_fips' => $area['county_fips']],
            [
                'name' => $area['name'],
                ...$bounds,
                'businesses_checked' => $checked,
                'flagged' => $flagged,
                'screened_at' => $now,
            ],
        );

        return [$removed, $kept];
    }
}
