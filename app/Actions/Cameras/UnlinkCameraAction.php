<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\CameraEnrollmentTicket;
use App\Support\Audit\AuditRecorder;
use Illuminate\Validation\ValidationException;

class UnlinkCameraAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Camera $camera, int $tenantId, ?int $actorUserId): void
    {
        if ((int) $camera->tenant_id !== $tenantId) {
            throw ValidationException::withMessages([
                'camera' => [__('camera.errors.unit_invalid')],
            ]);
        }

        $place = ['unit_id' => $camera->unit_id, 'clock_point_id' => $camera->clock_point_id];

        // Sleutel en verwachte MAC mee wissen: anders blijft deze camera aan deze
        // plek hangen en kan ze zich niet bij een andere prikklok inschrijven.
        $camera->forceFill([
            'forwarding_enabled' => false,
            'pairing_code' => null,
            'pairing_expires_at' => null,
            'device_hint' => null,
            'paired_at' => null,
            'token_hash' => null,
            'token_prefix' => null,
            'public_key' => null,
            'key_fingerprint' => null,
            'expected_mac' => null,
        ])->save();

        if ($place['clock_point_id'] !== null || $place['unit_id'] !== null) {
            CameraEnrollmentTicket::query()
                ->withoutGlobalScopes()
                ->whereNull('used_at')
                ->where(function ($query) use ($place): void {
                    if ($place['clock_point_id'] !== null) {
                        $query->orWhere('clock_point_id', $place['clock_point_id']);
                    }
                    if ($place['unit_id'] !== null) {
                        $query->orWhere('unit_id', $place['unit_id']);
                    }
                })
                ->delete();
        }

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'camera.unlinked',
            modelType: Camera::class,
            modelId: $camera->id,
            payload: $place,
        );
    }
}
