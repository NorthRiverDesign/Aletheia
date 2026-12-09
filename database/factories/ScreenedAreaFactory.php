<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\UsState;
use App\Models\ScreenedArea;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScreenedArea>
 */
class ScreenedAreaFactory extends Factory
{
    /**
     * Define the model's default state: Macomb County, Michigan.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'state' => UsState::Michigan,
            'county_fips' => '099',
            'name' => 'Macomb',
            'south' => 42.447055,
            'west' => -83.102891,
            'north' => 42.897541,
            'east' => -82.705966,
            'businesses_checked' => 1000,
            'flagged' => 10,
            'screened_at' => now(),
        ];
    }
}
