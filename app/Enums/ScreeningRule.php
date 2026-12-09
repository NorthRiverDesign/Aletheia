<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A pattern in public records worth a closer look. A match is a reason to check, not a finding:
 * most have an innocent explanation.
 */
enum ScreeningRule: string
{
    use HasOptions;

    case PppOverPayrollCap = 'ppp_over_payroll_cap';
    case PppRepeatDraw = 'ppp_repeat_draw';
    case SharedBorrowerAddress = 'shared_borrower_address';
    case SharedContractorAddress = 'shared_contractor_address';

    public function label(): string
    {
        return match ($this) {
            self::PppOverPayrollCap => 'PPP loan above the payroll cap per job',
            self::PppRepeatDraw => 'More than one PPP loan of the same draw',
            self::SharedBorrowerAddress => 'Many PPP borrowers at one address',
            self::SharedContractorAddress => 'Several federal award recipients at one address',
        };
    }

    /**
     * What the pattern is and why it can be innocent.
     */
    public function explanation(): string
    {
        return match ($this) {
            self::PppOverPayrollCap => 'The loan works out to more per reported job than PPP allowed for 2.5 months of capped pay and benefits (3.5 months for restaurants and hotels on a second draw). Overstated payroll is one cause; jobs reported after layoffs or data entry errors are others.',
            self::PppRepeatDraw => 'The same business at the same address received more than one first-draw or second-draw loan. Duplicate applications through different lenders are one cause; a canceled loan that was later replaced is another.',
            self::SharedBorrowerAddress => 'Six or more differently named businesses got PPP loans at the same street address and suite. Shell companies share addresses; so do shared offices, family businesses and registered agents.',
            self::SharedContractorAddress => 'Two or more differently named businesses received federal contracts or grants at the same street address and suite. Front companies share addresses with the firms behind them; so do related companies and business incubators.',
        };
    }

    /**
     * Every rule with what the map shows about it.
     *
     * @return list<array{value: string, label: string, explanation: string, vector: string}>
     */
    public static function details(): array
    {
        return array_map(fn (self $rule): array => [
            'value' => $rule->value,
            'label' => $rule->label(),
            'explanation' => $rule->explanation(),
            'vector' => $rule->vectorTitle(),
        ], self::cases());
    }

    /**
     * The numbers behind one flag of this rule, as short sentences.
     *
     * @param  array<string, mixed>  $flag
     * @return list<string>
     */
    public function facts(array $flag): array
    {
        $money = fn (int $cents): string => '$'.number_format(intdiv($cents, 100));
        $names = function (array $others, int $count): string {
            $shown = array_slice($others, 0, 3);
            $more = $count - 1 - count($shown);

            return implode(', ', $shown).($more > 0 ? " and {$more} more" : '');
        };

        $facts = [];

        foreach ($this === self::PppOverPayrollCap ? $flag['loans'] ?? [] : [] as $loan) {
            $facts[] = "Loan {$loan['loan']}: {$money($loan['amount_cents'])} for {$loan['jobs']} ".($loan['jobs'] === 1 ? 'job' : 'jobs')
                .", or {$money($loan['per_job_cents'])} per job against a limit of {$money($loan['limit_cents'])}.";
        }

        foreach ($this === self::PppRepeatDraw ? $flag['draws'] ?? [] : [] as $draw => $loans) {
            $facts[] = count($loans)." {$draw}-draw loans: ".implode(', ', $loans).'.';
        }

        return match ($this) {
            self::PppOverPayrollCap, self::PppRepeatDraw => $facts,
            self::SharedBorrowerAddress => ["{$flag['count']} PPP borrowers at this address, including {$names($flag['others'] ?? [], $flag['count'])}."],
            self::SharedContractorAddress => ["{$flag['count']} federal award recipients at this address, including {$names($flag['others'] ?? [], $flag['count'])}."],
        };
    }

    /**
     * The catalog vector an analysis of the business should check.
     */
    public function vectorTitle(): string
    {
        return match ($this) {
            self::PppOverPayrollCap, self::PppRepeatDraw => 'Pandemic relief loans to ineligible or fabricated businesses',
            self::SharedBorrowerAddress => 'Shell company vendors',
            self::SharedContractorAddress => 'Front companies winning small-business and DBE set-asides',
        };
    }
}
