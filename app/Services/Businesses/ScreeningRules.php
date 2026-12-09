<?php

declare(strict_types=1);

namespace App\Services\Businesses;

use App\Enums\ScreeningRule;

/**
 * Which businesses match a fraud-vector pattern, judged only from the public records gathered for
 * one area. Pure: no I/O, no state. Every threshold errs toward fewer pins, since most businesses
 * are legitimate and a flag is only a reason to look closer.
 *
 * @phpstan-type PppLoan array{loan: string, draw: 'first'|'second', amount_cents: int, jobs: int|null, approved: string, lender: string, forgiven_cents: int|null, naics: string|null}
 * @phpstan-type FederalTotal array{recipient_id: string, uei: string|null, kind: 'contracts'|'grants', amount_cents: int}
 * @phpstan-type Candidate array{name: string, name_key: string, address: string, city: string|null, zip5: string|null, address_key: string, ppp: list<PppLoan>, federal: list<FederalTotal>}
 * @phpstan-type Flag array<string, mixed>
 */
final class ScreeningRules
{
    /**
     * PPP lent 2.5 months of payroll, counting pay up to $100,000 a year per person plus
     * benefits, which SBA rules left outside that cap. Allowing $50,000 a year of benefits
     * gives 2.5 / 12 × $150,000 per job.
     */
    public const PAYROLL_CAP_PER_JOB_CENTS = 3_125_000;

    /** Restaurants and hotels (NAICS 72) could borrow 3.5 months on a second draw. */
    public const HOSPITALITY_SECOND_DRAW_CAP_PER_JOB_CENTS = 4_375_000;

    /**
     * Plazas and office buildings listed without suite numbers commonly have three to five
     * borrowers at one address; in Macomb, six or more picked out about ten addresses.
     */
    public const SHARED_BORROWER_MINIMUM = 6;

    /** Federal award recipients are few, so two at one address already stands out. */
    public const SHARED_RECIPIENT_MINIMUM = 2;

    /** Names of other businesses at the address kept as evidence on each flag. */
    public const OTHERS_KEPT = 20;

    /**
     * The flags for each candidate that matches at least one rule, keyed like the candidates.
     *
     * @param  array<string, Candidate>  $candidates
     * @return array<string, list<Flag>>
     */
    public static function screen(array $candidates): array
    {
        $borrowers = [];
        $recipients = [];

        foreach ($candidates as $candidate) {
            if (! self::hasStreet($candidate)) {
                continue;
            }

            if ($candidate['ppp'] !== []) {
                $borrowers[$candidate['address_key']][$candidate['name_key']] = $candidate['name'];
            }

            if ($candidate['federal'] !== []) {
                $recipients[$candidate['address_key']][$candidate['name_key']] = $candidate['name'];
            }
        }

        $flagged = [];

        foreach ($candidates as $key => $candidate) {
            $flags = array_values(array_filter([
                self::overPayrollCap($candidate['ppp']),
                self::repeatDraw($candidate['ppp']),
                $candidate['ppp'] !== [] && self::hasStreet($candidate)
                    ? self::sharedAddress(ScreeningRule::SharedBorrowerAddress, $candidate, $borrowers[$candidate['address_key']], self::SHARED_BORROWER_MINIMUM)
                    : null,
                $candidate['federal'] !== [] && self::hasStreet($candidate)
                    ? self::sharedAddress(ScreeningRule::SharedContractorAddress, $candidate, $recipients[$candidate['address_key']], self::SHARED_RECIPIENT_MINIMUM)
                    : null,
            ]));

            if ($flags !== []) {
                $flagged[$key] = $flags;
            }
        }

        return $flagged;
    }

    /**
     * The most a loan could be per reported job.
     *
     * @param  PppLoan  $loan
     */
    public static function perJobLimitCents(array $loan): int
    {
        return $loan['draw'] === 'second' && str_starts_with((string) $loan['naics'], '72')
            ? self::HOSPITALITY_SECOND_DRAW_CAP_PER_JOB_CENTS
            : self::PAYROLL_CAP_PER_JOB_CENTS;
    }

    /**
     * @param  list<PppLoan>  $loans
     * @return Flag|null
     */
    private static function overPayrollCap(array $loans): ?array
    {
        $over = [];

        foreach ($loans as $loan) {
            if (($loan['jobs'] ?? 0) <= 0) {
                continue;
            }

            $perJob = intdiv($loan['amount_cents'], $loan['jobs']);
            $limit = self::perJobLimitCents($loan);

            if ($perJob > $limit) {
                $over[] = [
                    'loan' => $loan['loan'],
                    'amount_cents' => $loan['amount_cents'],
                    'jobs' => $loan['jobs'],
                    'per_job_cents' => $perJob,
                    'limit_cents' => $limit,
                ];
            }
        }

        return $over === [] ? null : ['rule' => ScreeningRule::PppOverPayrollCap->value, 'loans' => $over];
    }

    /**
     * @param  list<PppLoan>  $loans
     * @return Flag|null
     */
    private static function repeatDraw(array $loans): ?array
    {
        $byDraw = [];

        foreach ($loans as $loan) {
            $byDraw[$loan['draw']][] = $loan['loan'];
        }

        $repeated = array_filter($byDraw, fn (array $numbers): bool => count($numbers) > 1);

        return $repeated === [] ? null : ['rule' => ScreeningRule::PppRepeatDraw->value, 'draws' => $repeated];
    }

    /**
     * @param  Candidate  $candidate
     * @param  array<string, string>  $namesHere  Every business at the address, by name key.
     * @return Flag|null
     */
    private static function sharedAddress(ScreeningRule $rule, array $candidate, array $namesHere, int $minimum): ?array
    {
        if (count($namesHere) < $minimum) {
            return null;
        }

        $others = array_values(array_diff_key($namesHere, [$candidate['name_key'] => true]));
        sort($others);

        return [
            'rule' => $rule->value,
            'count' => count($namesHere),
            'others' => array_slice($others, 0, self::OTHERS_KEPT),
        ];
    }

    /**
     * Records without a street can't be compared by address.
     *
     * @param  Candidate  $candidate
     */
    private static function hasStreet(array $candidate): bool
    {
        return ! str_starts_with($candidate['address_key'], '|');
    }
}
