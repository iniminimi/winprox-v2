<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use Laravel\Sanctum\PersonalAccessToken;

/** Trekt elke uploadsleutel voor prikklokversies in (van alle superusers). */
final class RevokeFirmwareUploadKeysAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(int $actorUserId): int
    {
        $tokens = PersonalAccessToken::query()->where('name', CreateFirmwareUploadKeyAction::NAME)->get(['id']);
        if ($tokens->isEmpty()) {
            return 0;
        }

        PersonalAccessToken::query()->whereIn('id', $tokens->pluck('id'))->delete();

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'firmware.upload_key_revoked',
            modelType: PersonalAccessToken::class,
            modelId: null,
            payload: ['count' => $tokens->count()],
        );

        return $tokens->count();
    }
}
