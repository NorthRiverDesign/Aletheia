<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\LinkKind;
use App\Enums\LinkOrigin;
use App\Models\Business;
use App\Models\BusinessLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusinessLink>
 */
class BusinessLinkFactory extends Factory
{
    /**
     * Define the model's default state: an unverified officer found by research.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'kind' => LinkKind::Person,
            'role' => 'Registered agent',
            'name' => fake()->name(),
            'match_key' => fn (array $attributes): string => BusinessLink::matchKey($attributes['kind'], $attributes['name']),
            'detail' => null,
            'source_url' => 'https://cofs.lara.state.mi.us/',
            'origin' => LinkOrigin::Research,
            'verified_at' => null,
        ];
    }

    public function verified(): static
    {
        return $this->state(fn () => ['verified_at' => now()]);
    }

    public function organization(string $name): static
    {
        return $this->state(fn () => ['kind' => LinkKind::Organization, 'role' => 'Parent company', 'name' => $name]);
    }
}
