<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Federal contract and grant recipients based in one county, with what each received, from the
 * USAspending API. Recipients come as totals rather than every award, which keeps the run small.
 *
 * @phpstan-import-type FederalTotal from ScreeningRules
 *
 * @phpstan-type RecipientRow array{name: string, address: string, city: string, zip5: string, federal: FederalTotal}
 */
class UsaSpendingSource
{
    /** USAspending only accepts one family of award types per search. */
    private const AWARD_TYPES = [
        'contracts' => ['A', 'B', 'C', 'D'],
        'grants' => ['02', '03', '04', '05'],
    ];

    private const PAGE_SIZE = 100;

    /**
     * @param  array{state: string, county_fips: string}  $area
     * @return Generator<int, RecipientRow>
     */
    public function recipients(array $area, CarbonImmutable $now, int $years, string $baseUrl): Generator
    {
        $addresses = [];

        foreach (self::AWARD_TYPES as $kind => $codes) {
            foreach ($this->totals($area, $codes, $now, $years, $baseUrl) as $total) {
                $id = $total['recipient_id'] ?? null;

                // Rolled-up rows such as redacted individuals have no recipient to look up.
                if (! is_string($id) || $id === '') {
                    continue;
                }

                $location = $addresses[$id] ??= $this->location($id, $baseUrl);

                yield [
                    'name' => trim((string) $total['name']),
                    'address' => trim(implode(' ', array_filter([$location['address_line1'] ?? null, $location['address_line2'] ?? null]))),
                    'city' => trim((string) ($location['city_name'] ?? '')),
                    'zip5' => substr((string) ($location['zip'] ?? ''), 0, 5),
                    'federal' => [
                        'recipient_id' => $id,
                        'uei' => $total['uei'] ?? null,
                        'kind' => $kind,
                        // The API sends dollars as JSON numbers; this is the one place they become cents.
                        'amount_cents' => (int) round((float) $total['amount'] * 100),
                    ],
                ];
            }
        }
    }

    /**
     * Federal award totals to recipients in a state whose name matches exactly, for someone waiting
     * on a page: one quick try each, no retries.
     *
     * @return list<array{recipient_id: string, name: string, kind: 'contracts'|'grants', amount_cents: int}>
     */
    public function named(string $name, string $state, CarbonImmutable $now, int $years, string $baseUrl): array
    {
        $found = [];
        $key = RecordKeys::name($name);

        foreach (self::AWARD_TYPES as $kind => $codes) {
            $results = Http::acceptJson()
                ->timeout(15)
                ->post("{$baseUrl}/search/spending_by_category/recipient/", [
                    'filters' => [
                        'time_period' => [['start_date' => $now->subYears($years)->toDateString(), 'end_date' => $now->toDateString()]],
                        'award_type_codes' => $codes,
                        // Punctuation such as "Inc." makes the search miss, so search by the plain name.
                        'recipient_search_text' => [$key],
                        'recipient_locations' => [['country' => 'USA', 'state' => $state]],
                    ],
                    'limit' => 25,
                    'page' => 1,
                ])
                ->throw()
                ->json('results');

            // The search matches loosely, so keep only the same business name.
            foreach (is_array($results) ? $results : [] as $result) {
                if (is_string($result['recipient_id'] ?? null) && RecordKeys::name((string) $result['name']) === $key) {
                    $found[] = [
                        'recipient_id' => $result['recipient_id'],
                        'name' => (string) $result['name'],
                        'kind' => $kind,
                        'amount_cents' => (int) round((float) $result['amount'] * 100),
                    ];
                }
            }
        }

        return $found;
    }

    /**
     * @param  array{state: string, county_fips: string}  $area
     * @param  list<string>  $codes
     * @return Generator<int, array<string, mixed>>
     */
    private function totals(array $area, array $codes, CarbonImmutable $now, int $years, string $baseUrl): Generator
    {
        $page = 1;

        do {
            $body = $this->http()
                ->post("{$baseUrl}/search/spending_by_category/recipient/", [
                    'filters' => [
                        'time_period' => [['start_date' => $now->subYears($years)->toDateString(), 'end_date' => $now->toDateString()]],
                        'award_type_codes' => $codes,
                        'recipient_locations' => [['country' => 'USA', 'state' => $area['state'], 'county' => $area['county_fips']]],
                    ],
                    'limit' => self::PAGE_SIZE,
                    'page' => $page,
                ])
                ->throw()
                ->json();

            if (! is_array($body['results'] ?? null)) {
                throw new DatasetUnreadable('USAspending sent an unexpected recipient list.');
            }

            yield from $body['results'];

            $page++;
        } while (($body['page_metadata']['hasNext'] ?? false) === true);
    }

    /**
     * @return array<string, mixed>
     */
    private function location(string $recipientId, string $baseUrl): array
    {
        $location = $this->http()->get("{$baseUrl}/recipient/{$recipientId}/")->throw()->json('location');

        if (! is_array($location)) {
            throw new DatasetUnreadable("USAspending sent no address for recipient {$recipientId}.");
        }

        return $location;
    }

    /**
     * Retries only what a wait can fix: dropped connections, rate limits and server errors.
     */
    private function http(): PendingRequest
    {
        return Http::acceptJson()
            ->timeout(60)
            ->retry(4, fn (int $attempt): int => $attempt * 2000, fn (Throwable $exception): bool => $exception instanceof ConnectionException
                || ($exception instanceof RequestException && ($exception->response->status() === 429 || $exception->response->serverError())));
    }
}
