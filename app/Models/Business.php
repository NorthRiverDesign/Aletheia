<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BusinessOrigin;
use App\Enums\ScreeningRule;
use App\Enums\UsState;
use App\Models\Concerns\Votable;
use Carbon\CarbonImmutable;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * A business worth a look: one that matched a screening rule, with only the public-record facts its
 * flags rest on, or one a member added or AI research turned up. Money is kept in whole cents.
 *
 * @phpstan-type PppLoan array{loan: string, draw: 'first'|'second', amount_cents: int, jobs: int|null, approved: string, lender: string, forgiven_cents: int|null, naics: string|null}
 * @phpstan-type FederalTotal array{recipient_id: string, uei: string|null, kind: 'contracts'|'grants', amount_cents: int}
 * @phpstan-type Flag array{rule: string, ...}
 *
 * @property int $id
 * @property string $name
 * @property BusinessOrigin $origin
 * @property string $name_key
 * @property string $address
 * @property string|null $city
 * @property UsState $state
 * @property string|null $zip5
 * @property string|null $county_fips
 * @property string $address_key
 * @property float|null $latitude
 * @property float|null $longitude
 * @property array{ppp: list<PppLoan>, federal: list<FederalTotal>} $records
 * @property list<Flag> $flags
 * @property list<string>|null $rules The rule values in `flags`, kept in step with them.
 * @property int $flag_count
 * @property int $votes_count
 * @property CarbonImmutable|null $screened_at
 * @property int|null $target_id
 * @property string|null $notes Why a member added it.
 * @property int|null $added_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'origin', 'name_key', 'address', 'city', 'state', 'zip5', 'county_fips', 'address_key', 'latitude', 'longitude', 'records', 'flags', 'flag_count', 'screened_at', 'target_id', 'notes', 'added_by'])]
class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory, Votable;

    /**
     * Screening creates most rows, so that is the default origin.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'origin' => 'screening',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'origin' => BusinessOrigin::class,
            'state' => UsState::class,
            'latitude' => 'float',
            'longitude' => 'float',
            'records' => 'array',
            'flags' => 'array',
            'rules' => 'array',
            'screened_at' => 'datetime',
        ];
    }

    /**
     * Keep the filterable rule list in step with the flags. A mutator rather than a model event,
     * so it also applies when seeding with model events disabled.
     *
     * @return Attribute<never, array<mixed>>
     */
    protected function flags(): Attribute
    {
        return Attribute::set(fn (array $value): array => [
            'flags' => json_encode(array_values($value)),
            'rules' => json_encode(array_values(array_unique(array_column($value, 'rule')))),
        ]);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /**
     * @return HasMany<DeepDive, $this>
     */
    public function deepDives(): HasMany
    {
        return $this->hasMany(DeepDive::class);
    }

    /**
     * The most recent deep dive, whatever its status.
     *
     * @return HasOne<DeepDive, $this>
     */
    public function latestDeepDive(): HasOne
    {
        return $this->hasOne(DeepDive::class)->latestOfMany();
    }

    /**
     * @return HasMany<BusinessLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(BusinessLink::class);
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
     * Businesses the map shows: flagged ones, and ones members added or research found. A
     * screened business whose flags cleared leaves the map, even when it is being investigated.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOnMap(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->where('flag_count', '>', 0)->orWhere('origin', '!=', BusinessOrigin::Screening));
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
        $lines = $this->screened_at === null
            ? [$this->origin->label().'.'.($this->notes !== null ? ' '.$this->notes : ''), '']
            : ["Flagged by public-record screening on {$this->screened_at->toFormattedDateString()}. A flag is a pattern worth checking, not a finding.", ''];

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
