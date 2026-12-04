<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Models\PlatformOtaSetting;

/** Noodrem: geen enkele prikklok krijgt nog een update aangeboden (of weer wel). */
final class SetFirmwareUpdatesStoppedAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(bool $stopped, int $actorUserId): PlatformOtaSetting
    {
        $setting = PlatformOtaSetting::query()->orderBy('id')->first() ?? new PlatformOtaSetting;
        $setting->forceFill([
            'updates_stopped' => $stopped,
            'changed_by' => $actorUserId,
        ])->save();

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: $stopped ? 'firmware.updates_stopped' : 'firmware.updates_resumed',
            modelType: PlatformOtaSetting::class,
            modelId: (int) $setting->id,
            payload: ['updates_stopped' => $stopped],
        );

        return $setting;
    }
}
