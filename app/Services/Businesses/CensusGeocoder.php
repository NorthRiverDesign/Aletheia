<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use Illuminate\Support\Facades\Http;

/**
 * Street addresses to map points, through the Census Bureau's free batch geocoder.
 */
class CensusGeocoder
{
    /** The service takes at most this many addresses per upload. */
    private const BATCH_SIZE = 10_000;

    /**
     * Points for the addresses the Census could match; unmatched ones are left out.
     *
     * @param  array<string, array{street: string, city: string|null, state: string, zip5: string|null}>  $addresses  Keyed by a caller's id.
     * @return array<string, array{latitude: float, longitude: float}>
     */
    public function locate(array $addresses, string $url): array
    {
        $points = [];

        foreach (array_chunk($addresses, self::BATCH_SIZE, true) as $batch) {
            $body = Http::timeout(600)
                ->attach('addressFile', $this->upload($batch), 'addresses.csv')
                ->post($url, ['benchmark' => 'Public_AR_Current'])
                ->throw()
                ->body();

            $answers = $this->parse($body);

            // An outage can answer with a 200 page that is not the CSV; better to stop than save
            // the businesses without pins.
            if (array_intersect_key($answers, $batch) === []) {
                throw new DatasetUnreadable('The Census geocoder did not answer for any of '.count($batch).' addresses.');
            }

            $points += array_filter($answers);
        }

        return $points;
    }

    /**
     * A point for one address, through the single-address service, which answers in a moment
     * where a batch upload can queue for a minute. Several candidates are only trusted when one
     * shares the address's ZIP code; otherwise the address stays unplaced rather than misplaced.
     *
     * @return array{latitude: float, longitude: float}|null
     */
    public function one(string $street, ?string $city, string $state, ?string $zip5, string $url): ?array
    {
        $matches = Http::timeout(20)
            ->get($url, array_filter([
                'street' => $street,
                'city' => $city,
                'state' => $state,
                'zip' => $zip5,
                'benchmark' => 'Public_AR_Current',
                'format' => 'json',
            ]))
            ->throw()
            ->json('result.addressMatches');

        $matches = array_values(array_filter(is_array($matches) ? $matches : [], fn (mixed $match): bool => is_numeric($match['coordinates']['y'] ?? null) && is_numeric($match['coordinates']['x'] ?? null)));
        $match = count($matches) === 1
            ? $matches[0]
            : (array_values(array_filter($matches, fn (array $match): bool => $zip5 !== null && ($match['addressComponents']['zip'] ?? null) === $zip5))[0] ?? null);

        return $match === null ? null : ['latitude' => (float) $match['coordinates']['y'], 'longitude' => (float) $match['coordinates']['x']];
    }

    /**
     * One "id, street, city, state, zip" line per address, quoted wherever needed.
     *
     * @param  array<string, array{street: string, city: string|null, state: string, zip5: string|null}>  $batch
     */
    private function upload(array $batch): string
    {
        $buffer = fopen('php://memory', 'w+b');

        if ($buffer === false) {
            throw new DatasetUnreadable('Could not build the geocoder upload.');
        }

        foreach ($batch as $id => $address) {
            fputcsv($buffer, [(string) $id, $address['street'], (string) $address['city'], $address['state'], (string) $address['zip5']], ',', '"', '');
        }

        rewind($buffer);
        $csv = (string) stream_get_contents($buffer);
        fclose($buffer);

        return $csv;
    }

    /**
     * Each answer line is "id, input, Match|No_Match|Tie, exactness, matched address, "lon,lat", ...".
     *
     * @return array<string, array{latitude: float, longitude: float}|null> Every id answered, null when unmatched.
     */
    private function parse(string $body): array
    {
        $points = [];

        foreach (preg_split('/\R/', trim($body)) ?: [] as $line) {
            $fields = str_getcsv($line, ',', '"', '');
            $id = (string) $fields[0];

            if (($fields[2] ?? null) !== 'Match' || ! isset($fields[5])) {
                $points[$id] = null;

                continue;
            }

            [$longitude, $latitude] = array_map('floatval', explode(',', (string) $fields[5]) + [1 => '']);

            $points[$id] = $latitude === 0.0 && $longitude === 0.0 ? null : ['latitude' => $latitude, 'longitude' => $longitude];
        }

        return $points;
    }
}
