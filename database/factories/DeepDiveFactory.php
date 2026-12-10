<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AnalysisStatus;
use App\Models\Business;
use App\Models\DeepDive;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeepDive>
 */
class DeepDiveFactory extends Factory
{
    /**
     * Define the model's default state: a completed deep dive.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'requested_by' => null,
            'status' => AnalysisStatus::Completed,
            'model' => 'grok-4.3',
            'summary' => fake()->sentence(12),
            'risk_score' => 40,
            'concerns' => [],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 500],
            'started_at' => now()->subMinutes(5),
            'completed_at' => now(),
        ];
    }

    public function queued(): static
    {
        return $this->state(fn () => [
            'status' => AnalysisStatus::Queued,
            'model' => null,
            'summary' => null,
            'risk_score' => null,
            'concerns' => null,
            'usage' => null,
            'started_at' => null,
            'completed_at' => null,
        ]);
    }
}
