<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Models\PlatformOtaSetting;

/** Hoeveel klant-prikklokken per groep in fase 2 (geldt voor uitrollen die daarna goedgekeurd worden). */
final class SetFirmwareBatchSizeAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(int $batchSize, int $actorUserId): PlatformOtaSetting
    {
        $setting = PlatformOtaSetting::query()->orderBy('id')->first() ?? new PlatformOtaSetting;
        $setting->forceFill([
            'batch_size' => max(1, min(50, $batchSize)),
            'changed_by' => $actorUserId,
        ])->save();

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'firmware.batch_size_changed',
            modelType: PlatformOtaSetting::class,
            modelId: (int) $setting->id,
            payload: ['batch_size' => $setting->batch_size],
        );

        return $setting;
    }
}
