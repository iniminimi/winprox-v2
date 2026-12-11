<?php

namespace Database\Factories;

use App\Enums\ShiftTypeKind;
use App\Models\PayrollCode;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PayrollCode> */
class PayrollCodeFactory extends Factory
{
    protected $model = PayrollCode::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'code' => fake()->unique()->numerify('###'),
            'label' => fake()->words(2, true),
            'kind' => ShiftTypeKind::Leave,
            'is_active' => true,
            'sort_order' => 0,
            'description' => null,
        ];
    }
}
