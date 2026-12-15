<?php

namespace Database\Factories;

use App\Models\DirectMessage;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DirectMessage> */
class DirectMessageFactory extends Factory
{
    protected $model = DirectMessage::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'sender_worker_id' => null,
            'sender_user_id' => null,
            'recipient_worker_id' => null,
            'recipient_user_id' => null,
            'description' => fake()->sentence(),
            'read_at' => null,
        ];
    }
}
