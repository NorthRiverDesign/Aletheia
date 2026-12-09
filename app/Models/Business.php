<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ScreeningRule;
use App\Enums\UsState;
use App\Models\Concerns\Votable;
use Carbon\CarbonImmutable;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A business that matched a screening rule, with only the public-record facts its flags rest on.
 * Money is kept in whole cents.
 *
 * @phpstan-type PppLoan array{loan: string, draw: 'first'|'second', amount_cents: int, jobs: int|null, approved: string, lender: string, forgiven_cents: int|null, naics: string|null}
 * @phpstan-type FederalTotal array{recipient_id: string, uei: string|null, kind: 'contracts'|'grants', amount_cents: int}
 * @phpstan-type Flag array{rule: string, ...}
 *
 * @property int $id
 * @property string $name
 * @property string $name_key
 * @property string $address
 * @property string|null $city
 * @property UsState $state
 * @property string|null $zip5
 * @property string $county_fips
 * @property string $address_key
 * @property float|null $latitude
 * @property float|null $longitude
 * @property array{ppp: list<PppLoan>, federal: list<FederalTotal>} $records
 * @property list<Flag> $flags
 * @property int $flag_count
 * @property int $votes_count
 * @property CarbonImmutable $screened_at
 * @property int|null $target_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'name_key', 'address', 'city', 'state', 'zip5', 'county_fips', 'address_key', 'latitude', 'longitude', 'records', 'flags', 'flag_count', 'screened_at', 'target_id'])]
class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory, Votable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => UsState::class,
            'latitude' => 'float',
            'longitude' => 'float',
            'records' => 'array',
            'flags' => 'array',
            'screened_at' => 'datetime',
        ];
    }

    /**
     * The target made from this business when someone asked for it to be investigated.
     *
     * @return BelongsTo<Target, $this>
     */
    public function target(): BelongsTo
    {
        return $this->belongsTo(Target::class);
    }

    /**
     * Businesses that currently match a rule. A promoted business keeps its row after its flags clear.
     *
     * @param  Builder<static>  $query
     */
    public function scopeFlagged(Builder $query): void
    {
        $query->where('flag_count', '>', 0);
    }

    /**
     * @return list<ScreeningRule>
     */
    public function rules(): array
    {
        return array_values(array_filter(array_map(
            fn (array $flag): ?ScreeningRule => ScreeningRule::tryFrom((string) $flag['rule']),
            $this->flags,
        )));
    }

    /**
     * What public-record screening found, for the description of a target made from the business.
     * It stays within the target form's 5,000 characters.
     */
    public function investigationSummary(): string
    {
        $lines = ["Flagged by public-record screening on {$this->screened_at->toFormattedDateString()}. A flag is a pattern worth checking, not a finding.", ''];

        foreach ($this->flags as $flag) {
            $rule = ScreeningRule::tryFrom((string) $flag['rule']);

            if ($rule !== null) {
                $lines[] = $rule->label().':';
                array_push($lines, ...array_map(fn (string $fact): string => '- '.$fact, $rule->facts($flag)));
            }
        }

        $lines[] = '';
        $lines[] = sprintf(
            'Address: %s, %s, %s %s. PPP loans: %d totaling $%s. Federal awards in the last %d years: $%s.',
            $this->address,
            $this->city ?? 'unknown city',
            $this->state->value,
            $this->zip5 ?? '',
            count($this->records['ppp'] ?? []),
            number_format(intdiv($this->pppTotalCents(), 100)),
            config()->integer('businesses.usaspending.years'),
            number_format(intdiv($this->federalTotalCents(), 100)),
        );

        return Str::limit(implode("\n", $lines), 4990);
    }

    public function pppTotalCents(): int
    {
        return array_sum(array_column($this->records['ppp'] ?? [], 'amount_cents'));
    }

    public function federalTotalCents(): int
    {
        return array_sum(array_column($this->records['federal'] ?? [], 'amount_cents'));
    }
}
