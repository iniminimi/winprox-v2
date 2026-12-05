<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Enums\FirmwareReleaseStatus;
use App\Models\FirmwareRelease;
use InvalidArgumentException;

/** Superuser wijst een versie af, met een reden. Geen enkele prikklok krijgt ze. */
final class RejectFirmwareReleaseAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(FirmwareRelease $release, string $reason, int $actorUserId): FirmwareRelease
    {
        if (! $release->isPending()) {
            throw new InvalidArgumentException('ota_not_pending');
        }

        $release->forceFill([
            'status' => FirmwareReleaseStatus::Rejected->value,
            'rejected_reason' => trim($reason),
            'reviewed_by' => $actorUserId,
            'reviewed_at' => now(),
        ])->save();

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'firmware.release_rejected',
            modelType: FirmwareRelease::class,
            modelId: (int) $release->id,
            payload: [
                'name' => $release->variant->label().' '.$release->version,
                'reason' => trim($reason),
            ],
        );

        return $release;
    }
}
