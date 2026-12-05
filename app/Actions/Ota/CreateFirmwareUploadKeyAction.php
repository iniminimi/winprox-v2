<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Uploadsleutel voor scripts/sign_release.py --upload: een Sanctum-token met ALLEEN
 * de ability firmware:upload, op naam van de superuser die ze maakt. Er is er hooguit één:
 * een nieuwe sleutel trekt de vorige in. De sleutel zelf wordt maar één keer getoond.
 * Elders in de API werkt deze sleutel niet (AppServiceProvider, Sanctum-controle).
 */
final class CreateFirmwareUploadKeyAction
{
    public const NAME = 'firmware-upload';

    public const ABILITY = 'firmware:upload';

    public function __construct(
        private LogAuditAction $audit,
        private RevokeFirmwareUploadKeysAction $revoke,
    ) {}

    public function handle(User $owner): string
    {
        $this->revoke->handle((int) $owner->id);

        $plain = $owner->createToken(self::NAME, [self::ABILITY])->plainTextToken;
        $token = PersonalAccessToken::query()
            ->where('tokenable_type', $owner->getMorphClass())
            ->where('tokenable_id', $owner->id)
            ->where('name', self::NAME)
            ->latest('id')
            ->first();

        $this->audit->handle(
            userId: (int) $owner->id,
            tenantId: null,
            action: 'firmware.upload_key_created',
            modelType: PersonalAccessToken::class,
            modelId: (int) $token?->id,
            payload: ['name' => self::NAME, 'abilities' => [self::ABILITY]],
        );

        return $plain;
    }
}
