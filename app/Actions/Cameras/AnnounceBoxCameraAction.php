<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\CameraBoxArrival;
use App\Models\ClockPoint;
use App\Support\Ops\HardwareMac;
use Illuminate\Validation\ValidationException;

final class AnnounceBoxCameraAction
{
    public function __construct(private AttachBoxCameraAction $attach) {}

    /**
     * @return array{status: string, camera_key: ?string}
     */
    public function handle(string $screenMac, string $cameraMac): array
    {
        $screen = HardwareMac::normalize($screenMac);
        $camera = HardwareMac::normalize($cameraMac);
        if (! HardwareMac::isValid($screen) || ! HardwareMac::isValid($camera)) {
            throw ValidationException::withMessages([
                'screen' => [__('time.clock_displays.pending.camera_invalid')],
            ]);
        }

        $point = ClockPoint::withoutGlobalScope('tenant')
            ->where('display_device_hint', $screen)
            ->whereNotNull('display_paired_at')
            ->first();

        if ($point === null) {
            CameraBoxArrival::query()->updateOrCreate(
                ['screen_mac' => $screen],
                ['camera_mac' => $camera],
            );

            return [
                'status' => 'waiting',
                'camera_key' => null,
            ];
        }

        return [
            'status' => 'paired',
            'camera_key' => $this->attach->handle($point, $camera, null),
        ];
    }
}
