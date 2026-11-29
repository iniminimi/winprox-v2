<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\CameraBoxArrival;
use App\Models\ClockPoint;
use App\Support\Audit\AuditRecorder;

/**
 * De camera die via het scherm op wifi kwam, hoort bij dat klokscherm.
 * Een andere camera op hetzelfde scherm neemt de plaats van de vorige over.
 */
final class AttachBoxCameraAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(ClockPoint $point, string $cameraMac, ?int $actorUserId): string
    {
        $screenMac = strtoupper($point->display_device_hint ?? '');
        $existing = Camera::query()
            ->withoutGlobalScopes()
            ->where('clock_point_id', $point->id)
            ->first();

        $arrival = CameraBoxArrival::query()->updateOrCreate(
            ['screen_mac' => $screenMac],
            ['camera_mac' => $cameraMac],
        );

        if ($existing !== null && $existing->device_hint === $cameraMac && $existing->isLinked() && $arrival->camera_key !== null) {
            $existing->last_seen_at = now();
            $existing->save();

            return $arrival->camera_key;
        }

        $replaced = $existing !== null && $existing->device_hint !== $cameraMac && $existing->isLinked();
        $token = Camera::issueToken();
        $camera = $existing ?? new Camera;
        $camera->tenant_id = $point->tenant_id;
        $camera->clock_point_id = $point->id;
        $camera->unit_id = $existing?->unit_id;
        $camera->device_hint = $cameraMac;
        $camera->token_hash = $token['hash'];
        $camera->token_prefix = $token['prefix'];
        $camera->paired_at = now();
        $camera->last_seen_at = now();
        $camera->pairing_code = null;
        $camera->pairing_expires_at = null;
        $camera->save();

        $arrival->camera_key = $token['plain'];
        $arrival->camera_mac = $cameraMac;
        $arrival->save();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $point->tenant_id,
            action: $replaced ? 'camera.replaced_on_screen' : 'camera.paired_with_screen',
            modelType: Camera::class,
            modelId: (int) $camera->id,
            payload: [
                'clock_point_id' => $point->id,
                'screen_mac' => $screenMac,
                'camera_mac' => $cameraMac,
            ],
        );

        return $token['plain'];
    }
}
