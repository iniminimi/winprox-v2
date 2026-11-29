<?php

namespace Database\Factories;

use App\Models\CameraEnrollmentTicket;
use App\Models\ClockPoint;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CameraEnrollmentTicket>
 */
class CameraEnrollmentTicketFactory extends Factory
{
    protected $model = CameraEnrollmentTicket::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'clock_point_id' => ClockPoint::factory(),
            'ticket_hash' => hash('sha256', 'wptkt_'.Str::lower(Str::random(40))),
            'camera_fingerprint' => hash('sha256', Str::random(65)),
            'expires_at' => now()->addMinutes(10),
        ];
    }
}
