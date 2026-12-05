<?php

namespace App\Actions\Api;

use App\Models\User;
use App\Support\Audit\AuditRecorder;
use InvalidArgumentException;
use Laravel\Sanctum\PersonalAccessToken;

class CreateApiTokenAction
{
    public function __construct(private AuditRecorder $audit) {}

    /**
     * Sleutel hoort bij de organisatie: ze hangt aan de oudste actieve beheerder,
     * zodat de API op die tenant blijft en niet op het platformaccount.
     *
     * @param  list<string>  $abilities
     */
    public function handle(int $tenantId, string $name, array $abilities, int $actorUserId): string
    {
        $owner = User::query()
            ->where('tenant_id', $tenantId)
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->where('is_superuser', false)
            ->orderBy('id')
            ->first();

        if (! $owner instanceof User) {
            throw new InvalidArgumentException('api_token_no_admin');
        }

        $plain = $owner->createToken($name, $abilities)->plainTextToken;

        $token = $owner->tokens()->orderByDesc('id')->first();
        if ($token instanceof PersonalAccessToken) {
            $this->audit->record(
                userId: $actorUserId,
                tenantId: $tenantId,
                action: 'api_token.created',
                modelType: PersonalAccessToken::class,
                modelId: (int) $token->id,
                payload: ['id' => $token->id, 'name' => $name, 'abilities' => $abilities],
            );
        }

        return $plain;
    }
}
