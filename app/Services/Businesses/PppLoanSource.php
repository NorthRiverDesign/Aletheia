<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use Closure;
use DateTimeImmutable;
use Generator;
use GuzzleHttp\Psr7\StreamWrapper;
use Illuminate\Support\Facades\Http;

/**
 * Paycheck Protection Program loans for one county, read row by row from SBA's loan-level CSV
 * files. Downloads are streamed and filtered as they arrive, so nothing is kept on disk.
 *
 * @phpstan-import-type PppLoan from ScreeningRules
 *
 * @phpstan-type PppRow array{name: string, address: string, city: string, borrower_state: string, zip5: string, loan: PppLoan}
 */
class PppLoanSource
{
    /** Rows between progress reports. */
    private const PROGRESS_EVERY = 20_000;

    /** Columns this reads, found by name since the files have more than fifty. */
    private const COLUMNS = [
        'LoanNumber', 'DateApproved', 'ProcessingMethod', 'BorrowerName', 'BorrowerAddress', 'BorrowerCity',
        'BorrowerState', 'BorrowerZip', 'CurrentApprovalAmount', 'ServicingLenderName', 'ProjectCountyName',
        'ProjectState', 'JobsReported', 'NAICSCode', 'BusinessType', 'ForgivenessAmount',
    ];

    /**
     * Loans whose project is in the area, from businesses rather than individuals.
     *
     * @param  array{state: string, ppp_county: string}  $area
     * @param  list<string>  $sources  URLs or local file paths.
     * @param  list<string>  $individualTypes  Business types that are people, not businesses.
     * @param  (Closure(int $file, int $read, int|null $length): void)|null  $progress  Told how far into which file the read is, now and then.
     * @return Generator<int, PppRow>
     */
    public function loans(array $area, array $sources, array $individualTypes, ?Closure $progress = null): Generator
    {
        foreach ($sources as $index => $source) {
            yield from $this->read($source, $area, $individualTypes, fn (int $read, ?int $length) => $progress?->__invoke($index, $read, $length));
        }
    }

    /**
     * @param  array{state: string, ppp_county: string}  $area
     * @param  list<string>  $individualTypes
     * @param  Closure(int $read, int|null $length): void  $progress
     * @return Generator<int, PppRow>
     */
    private function read(string $source, array $area, array $individualTypes, Closure $progress): Generator
    {
        [$handle, $length] = $this->open($source);
        $county = RecordKeys::county($area['ppp_county']);
        $rows = 0;

        try {
            $columns = $this->columns($handle, $source);

            while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                if (++$rows % self::PROGRESS_EVERY === 0) {
                    $progress((int) ftell($handle), $length);
                }

                if (count($row) < count($columns)) {
                    continue;
                }

                $value = fn (string $column): string => self::text($row[$columns[$column]]);

                if ($value('ProjectState') !== $area['state']
                    || RecordKeys::county($value('ProjectCountyName')) !== $county
                    || in_array($value('BusinessType'), $individualTypes, true)) {
                    continue;
                }

                yield [
                    'name' => $value('BorrowerName'),
                    'address' => $value('BorrowerAddress'),
                    'city' => $value('BorrowerCity'),
                    'borrower_state' => $value('BorrowerState'),
                    'zip5' => substr((string) preg_replace('/\D/', '', $value('BorrowerZip')), 0, 5),
                    'loan' => [
                        'loan' => $value('LoanNumber'),
                        'draw' => $value('ProcessingMethod') === 'PPS' ? 'second' : 'first',
                        'amount_cents' => Cents::parse($value('CurrentApprovalAmount')) ?? 0,
                        'jobs' => is_numeric($value('JobsReported')) ? (int) $value('JobsReported') : null,
                        'approved' => self::date($value('DateApproved')),
                        'lender' => $value('ServicingLenderName'),
                        'forgiven_cents' => Cents::parse($value('ForgivenessAmount')),
                        'naics' => $value('NAICSCode') !== '' ? $value('NAICSCode') : null,
                    ],
                ];
            }

            $this->assertComplete($handle, $length, $source);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array{0: resource, 1: int|null} The stream, and how many bytes it should hold if known.
     */
    private function open(string $source): array
    {
        if (is_file($source)) {
            $handle = fopen($source, 'rb');

            if ($handle === false) {
                throw new DatasetUnreadable("Can't open {$source}.");
            }

            return [$handle, filesize($source) ?: null];
        }

        // Streamed, so a file of hundreds of megabytes is read as it downloads; the read timeout
        // only trips when the server stops sending.
        $response = Http::withOptions(['stream' => true, 'read_timeout' => 120])
            ->connectTimeout(30)
            ->timeout(3600)
            ->get($source)
            ->throw();

        // A compressed transfer reports the compressed size, which can't be compared with what is read.
        $length = $response->header('Content-Encoding') === '' && is_numeric($response->header('Content-Length'))
            ? (int) $response->header('Content-Length')
            : null;

        return [StreamWrapper::getResource($response->toPsrResponse()->getBody()), $length];
    }

    /**
     * @param  resource  $handle
     * @return array<string, int>
     */
    private function columns($handle, string $source): array
    {
        $header = fgetcsv($handle, null, ',', '"', '');

        if ($header === false) {
            throw new DatasetUnreadable("{$source} is empty.");
        }

        $positions = array_flip(array_map(fn (?string $name): string => trim((string) $name, "\u{FEFF} \t"), $header));
        $missing = array_diff(self::COLUMNS, array_keys($positions));

        if ($missing !== []) {
            throw new DatasetUnreadable("{$source} is missing columns: ".implode(', ', $missing).'. SBA may have changed the file layout.');
        }

        return $positions;
    }

    /**
     * A dropped connection looks like the end of the file, so check that all of it arrived.
     *
     * @param  resource  $handle
     */
    private function assertComplete($handle, ?int $length, string $source): void
    {
        $read = ftell($handle);

        if ($length !== null && $read !== false && $read < $length) {
            throw new DatasetUnreadable("{$source} ended after {$read} of {$length} bytes.");
        }
    }

    /**
     * "05/01/2020" as "2020-05-01"; anything else is kept as given.
     */
    private static function date(string $value): string
    {
        $date = DateTimeImmutable::createFromFormat('!m/d/Y', $value);

        return $date !== false ? $date->format('Y-m-d') : $value;
    }

    /**
     * The files are Windows-1252; anything already valid UTF-8 is left alone.
     */
    private static function text(?string $value): string
    {
        $value = trim((string) $value);

        return mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
    }
}
