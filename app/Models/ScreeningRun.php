<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AnalysisStatus;
use App\Enums\UsState;
use Carbon\CarbonImmutable;
use Database\Factories\ScreeningRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One screening of one county, started from the app, with how far it has got.
 *
 * @property int $id
 * @property UsState $state
 * @property string $county_fips
 * @property string $county_name
 * @property AnalysisStatus $status
 * @property string|null $stage
 * @property int|null $progress Percent, while it can be measured.
 * @property array{checked: int, flagged: int, placed: int, unplaced: int, removed: int, kept: int, borrowers_elsewhere: int}|null $result
 * @property string|null $error
 * @property int|null $requested_by
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['state', 'county_fips', 'county_name', 'status', 'stage', 'progress', 'result', 'error', 'requested_by', 'started_at', 'finished_at'])]
class ScreeningRun extends Model
{
    /** @use HasFactory<ScreeningRunFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => UsState::class,
            'status' => AnalysisStatus::class,
            'progress' => 'integer',
            'result' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * Runs waiting for or running on a queue worker.
     *
     * @param  Builder<static>  $query
     */
    public function scopeInProgress(Builder $query): void
    {
        $query->whereIn('status', [AnalysisStatus::Queued, AnalysisStatus::Running]);
    }

    /**
     * What to show: runs in progress for everyone, and recent failures for admins to retry.
     *
     * @param  Builder<static>  $query
     */
    public function scopeShownTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereIn('status', [AnalysisStatus::Queued, AnalysisStatus::Running])
            ->when($user->is_admin, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                ->where('status', AnalysisStatus::Failed)
                ->where('finished_at', '>=', now()->subDay()))))
            ->latest('id');
    }

    /**
     * The area BusinessScreen screens, built from the run.
     *
     * @return array{name: string, state: string, state_fips: string, county_fips: string, ppp_county: string}
     */
    public function area(): array
    {
        return [
            'name' => $this->county_name,
            'state' => $this->state->value,
            'state_fips' => $this->state->fips(),
            'county_fips' => $this->county_fips,
            'ppp_county' => $this->county_name,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
