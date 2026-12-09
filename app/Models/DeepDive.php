<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AnalysisStatus;
use Carbon\CarbonImmutable;
use Database\Factories\DeepDiveFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * AI research into one business: who runs it, what it is tied to, and what looks wrong. The people,
 * organizations and addresses it finds are stored as the business's links, unverified until a
 * reviewer confirms them.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $requested_by
 * @property AnalysisStatus $status
 * @property string|null $model
 * @property string|null $summary
 * @property int|null $risk_score
 * @property list<array{title: string, detail: string, url: string|null}>|null $concerns
 * @property array<string, int|float>|null $usage
 * @property string|null $error
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['business_id', 'requested_by', 'status', 'model', 'summary', 'risk_score', 'concerns', 'usage', 'error', 'started_at', 'completed_at'])]
class DeepDive extends Model
{
    /** @use HasFactory<DeepDiveFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => AnalysisStatus::class,
            'risk_score' => 'integer',
            'concerns' => 'array',
            'usage' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Hours before a business can be researched again after a completed deep dive.
     */
    public static function cooldownHours(): int
    {
        return max(0, config()->integer('analysis.deep_dive_cooldown_hours'));
    }

    /**
     * Deep dives that hold back a new one of the same business: in progress, or completed within the cooldown.
     *
     * @param  Builder<static>  $query
     */
    public function scopeBlockingRerun(Builder $query): void
    {
        $hours = self::cooldownHours();

        $query->where(fn (Builder $query) => $query
            ->whereIn('status', [AnalysisStatus::Queued, AnalysisStatus::Running])
            ->when($hours > 0, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                ->where('status', AnalysisStatus::Completed)
                ->where('completed_at', '>=', now()->subHours($hours)))));
    }

    public function isInProgress(): bool
    {
        return in_array($this->status, [AnalysisStatus::Queued, AnalysisStatus::Running], true);
    }

    /**
     * When the business may be researched again, if a completed deep dive is still cooling down.
     */
    public function cooldownUntil(): ?CarbonImmutable
    {
        $hours = self::cooldownHours();

        if ($this->status !== AnalysisStatus::Completed || $this->completed_at === null || $hours === 0) {
            return null;
        }

        $until = $this->completed_at->addHours($hours);

        return $until->isFuture() ? $until : null;
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return HasMany<BusinessLink, $this>
     */
    public function links(): HasMany
    {
        return $this->hasMany(BusinessLink::class);
    }
}
