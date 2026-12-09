<?php

namespace Database\Seeders;

use App\Enums\ProposalStatus;
use App\Enums\TargetType;
use App\Enums\UsState;
use App\Models\Target;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->admin()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->call([VectorCatalogSeeder::class, ReferenceCatalogSeeder::class, MichiganCatalogSeeder::class]);

        // Sample targets in Metro Detroit, the default home region.
        $targets = [
            ['name' => 'City of Detroit', 'type' => TargetType::City, 'region' => 'Wayne County', 'website' => 'https://detroitmi.gov/', 'latitude' => 42.329762, 'longitude' => -83.044010],
            ['name' => 'Wayne County', 'type' => TargetType::County, 'region' => 'Wayne County', 'website' => 'https://www.waynecountymi.gov/', 'latitude' => 42.329700, 'longitude' => -83.045800],
            ['name' => 'Oakland County', 'type' => TargetType::County, 'region' => 'Oakland County', 'website' => 'https://www.oakgov.com/', 'latitude' => 42.659400, 'longitude' => -83.336000],
            ['name' => 'Macomb County', 'type' => TargetType::County, 'region' => 'Macomb County', 'website' => 'https://www.macombgov.org/', 'latitude' => 42.597000, 'longitude' => -82.878000],
        ];

        foreach ($targets as $target) {
            Target::factory()->create([...$target, 'state' => UsState::Michigan, 'user_id' => null, 'description' => null, 'status' => ProposalStatus::Active]);
        }

        Target::factory()->proposed()->create([
            'user_id' => null,
            'name' => 'Detroit Public Schools Community District',
            'type' => TargetType::Agency,
            'region' => 'Wayne County',
            'state' => UsState::Michigan,
            'website' => 'https://www.detroitk12.org/',
            'latitude' => 42.358600,
            'longitude' => -83.069100,
            'description' => 'Large district budget with many vendor contracts.',
        ]);
    }
}
