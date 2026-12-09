<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ScreeningRule;
use App\Enums\UsState;
use App\Models\Business;
use App\Services\Businesses\RecordKeys;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Business>
 */
class BusinessFactory extends Factory
{
    /**
     * Define the model's default state: a Macomb County business flagged for an outsized PPP loan.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = strtoupper(fake()->unique()->company());
        $address = fake()->buildingNumber().' '.strtoupper(fake()->streetName());
        $zip = '48038';
        $loan = (string) fake()->unique()->numerify('##########');

        return [
            'name' => $name,
            'name_key' => fn (array $attributes): string => RecordKeys::name($attributes['name']),
            'address' => $address,
            'city' => 'CLINTON TOWNSHIP',
            'state' => UsState::Michigan,
            'zip5' => $zip,
            'county_fips' => '099',
            'address_key' => fn (array $attributes): string => RecordKeys::address($attributes['address'], $attributes['zip5']),
            'latitude' => fake()->latitude(42.5, 42.85),
            'longitude' => fake()->longitude(-83.05, -82.8),
            'records' => [
                'ppp' => [[
                    'loan' => $loan,
                    'draw' => 'first',
                    'amount_cents' => 9_000_000,
                    'jobs' => 1,
                    'approved' => '2020-05-01',
                    'lender' => 'Example Bank',
                    'forgiven_cents' => 9_000_000,
                    'naics' => '541110',
                ]],
                'federal' => [],
            ],
            'flags' => [[
                'rule' => ScreeningRule::PppOverPayrollCap->value,
                'loans' => [['loan' => $loan, 'amount_cents' => 9_000_000, 'jobs' => 1, 'per_job_cents' => 9_000_000, 'limit_cents' => 3_125_000]],
            ]],
            'flag_count' => 1,
            'screened_at' => now(),
            'target_id' => null,
        ];
    }

    /**
     * A business whose address could not be placed on the map.
     */
    public function unplaced(): static
    {
        return $this->state(fn () => ['latitude' => null, 'longitude' => null]);
    }

    /**
     * A business at a given point.
     */
    public function at(float $latitude, float $longitude): static
    {
        return $this->state(fn () => ['latitude' => $latitude, 'longitude' => $longitude]);
    }
}
