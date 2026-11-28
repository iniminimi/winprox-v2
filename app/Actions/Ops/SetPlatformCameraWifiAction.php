<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Actions\Audit\LogAuditAction;
use App\Models\PlatformCameraWifi;
use Illuminate\Validation\ValidationException;

final class SetPlatformCameraWifiAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(string $ssid, string $password, int $actorUserId): PlatformCameraWifi
    {
        $ssid = trim($ssid);
        if ($ssid === '' || strlen($ssid) > 32) {
            throw ValidationException::withMessages([
                'wifiSsid' => [__('ops.devices.wifi_ssid_invalid')],
            ]);
        }

        $current = PlatformCameraWifi::current();
        if ($password !== '') {
            if (strlen($password) < 8 || strlen($password) > 63) {
                throw ValidationException::withMessages([
                    'wifiPassword' => [__('ops.devices.wifi_password_invalid')],
                ]);
            }
        } elseif ($current === null || $current->password === '') {
            throw ValidationException::withMessages([
                'wifiPassword' => [__('ops.devices.wifi_password_invalid')],
            ]);
        }

        $row = $current ?? new PlatformCameraWifi;
        $row->ssid = $ssid;
        if ($password !== '') {
            $row->password = $password;
        }
        $row->save();

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'platform_camera_wifi.updated',
            modelType: PlatformCameraWifi::class,
            modelId: (int) $row->id,
            payload: ['ssid' => $ssid],
        );

        return $row;
    }
}
