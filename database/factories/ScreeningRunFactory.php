<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AnalysisStatus;
use App\Enums\UsState;
use App\Models\ScreeningRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScreeningRun>
 */
class ScreeningRunFactory extends Factory
{
    /**
     * Define the model's default state: Macomb County, queued.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'state' => UsState::Michigan,
            'county_fips' => '099',
            'county_name' => 'Macomb',
            'status' => AnalysisStatus::Queued,
        ];
    }
}
