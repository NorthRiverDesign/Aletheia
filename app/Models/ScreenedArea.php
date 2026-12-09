<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UsState;
use Carbon\CarbonImmutable;
use Database\Factories\ScreenedAreaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A county whose businesses were screened, with its outline's bounding box.
 *
 * @property int $id
 * @property UsState $state
 * @property string $county_fips
 * @property string $name
 * @property float $south
 * @property float $west
 * @property float $north
 * @property float $east
 * @property int $businesses_checked
 * @property int $flagged
 * @property CarbonImmutable $screened_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['state', 'county_fips', 'name', 'south', 'west', 'north', 'east', 'businesses_checked', 'flagged', 'screened_at'])]
class ScreenedArea extends Model
{
    /** @use HasFactory<ScreenedAreaFactory> */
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
            'south' => 'float',
            'west' => 'float',
            'north' => 'float',
            'east' => 'float',
            'screened_at' => 'datetime',
        ];
    }

    /**
     * Areas whose bounding box overlaps the given one.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOverlapping(Builder $query, float $south, float $west, float $north, float $east): void
    {
        $query->where('south', '<=', $north)
            ->where('north', '>=', $south)
            ->where('west', '<=', $east)
            ->where('east', '>=', $west);
    }
}
