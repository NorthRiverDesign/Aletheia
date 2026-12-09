<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LinkKind;
use App\Enums\LinkOrigin;
use App\Enums\UsState;
use App\Services\Businesses\RecordKeys;
use Carbon\CarbonImmutable;
use Database\Factories\BusinessLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person, organization or address tied to a business, with where the tie was found. Two
 * businesses with a link of the same kind and match key are connected.
 *
 * @property int $id
 * @property int $business_id
 * @property int|null $deep_dive_id
 * @property LinkKind $kind
 * @property string|null $role e.g. "Registered agent", "Parent company", "Mailing address".
 * @property string $name The person's or organization's name, or the full address.
 * @property string $match_key
 * @property string|null $street
 * @property string|null $city
 * @property UsState|null $state
 * @property string|null $zip5
 * @property string|null $detail
 * @property string|null $source_url
 * @property LinkOrigin $origin
 * @property CarbonImmutable|null $verified_at
 * @property int|null $verified_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['business_id', 'deep_dive_id', 'kind', 'role', 'name', 'match_key', 'street', 'city', 'state', 'zip5', 'detail', 'source_url', 'origin', 'verified_at', 'verified_by'])]
class BusinessLink extends Model
{
    /** @use HasFactory<BusinessLinkFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LinkKind::class,
            'origin' => LinkOrigin::class,
            'state' => UsState::class,
            'verified_at' => 'datetime',
        ];
    }

    /**
     * The comparison key for a name, or for an address given as its street and ZIP code, so it
     * compares like business addresses do.
     */
    public static function matchKey(LinkKind $kind, string $name, ?string $zip5 = null): string
    {
        return $kind === LinkKind::Address ? RecordKeys::address($name, $zip5) : RecordKeys::name($name);
    }

    /**
     * Links members can see: research stays with reviewers until one verifies it.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if (! $user->is_admin) {
            $query->where(fn (Builder $query) => $query->whereNotNull('verified_at')->orWhere('origin', LinkOrigin::Member));
        }
    }

    /**
     * The same rule as the visibleTo scope, for one link.
     */
    public function isVisibleTo(User $user): bool
    {
        return $user->is_admin || $this->verified_at !== null || $this->origin === LinkOrigin::Member;
    }

    /**
     * Whether a reviewer, or research, stands behind the link, so members may not rewrite it.
     */
    public function isReviewed(): bool
    {
        return $this->verified_at !== null || $this->origin === LinkOrigin::Research;
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return BelongsTo<DeepDive, $this>
     */
    public function deepDive(): BelongsTo
    {
        return $this->belongsTo(DeepDive::class);
    }
}
