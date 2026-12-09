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
