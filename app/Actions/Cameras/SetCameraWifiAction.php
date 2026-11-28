<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Support\Audit\AuditRecorder;
use Illuminate\Validation\ValidationException;

class SetCameraWifiAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Camera $camera, string $ssid, string $password, int $tenantId, ?int $actorUserId): void
    {
        if ((int) $camera->tenant_id !== $tenantId) {
            throw ValidationException::withMessages([
                'wifiSsid' => [__('camera.errors.unit_invalid')],
            ]);
        }

        $ssid = trim($ssid);
        if ($ssid === '' || strlen($ssid) > 32) {
            throw ValidationException::withMessages([
                'wifiSsid' => [__('camera.wifi.ssid_invalid')],
            ]);
        }

        $updates = ['wifi_ssid' => $ssid];
        if ($password !== '') {
            if (strlen($password) < 8 || strlen($password) > 63) {
                throw ValidationException::withMessages([
                    'wifiPassword' => [__('camera.wifi.password_invalid')],
                ]);
            }
            $updates['wifi_password'] = $password;
        } elseif (! $camera->hasWifiPassword()) {
            throw ValidationException::withMessages([
                'wifiPassword' => [__('camera.wifi.password_invalid')],
            ]);
        }

        $camera->update($updates);

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'camera.wifi_updated',
            modelType: Camera::class,
            modelId: $camera->id,
            payload: [
                'unit_id' => $camera->unit_id,
                'wifi_ssid' => $ssid,
            ],
        );
    }
};
