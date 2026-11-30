<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Tenant> */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            // Productiestandaard is uit. Tests houden de vertaalpijplijn aan.
            'translations_enabled' => true,
            // Productiestandaard is aan. Tests houden icoon-aanmelden en een verborgen evacuatielijst.
            'time_require_worker_pin' => false,
            'time_evacuation_list' => false,
        ];
    }
}
