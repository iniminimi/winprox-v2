<?php

namespace App\Actions\Api;

use App\Models\User;
use App\Support\Audit\AuditRecorder;
use Laravel\Sanctum\PersonalAccessToken;

class RevokeApiTokenAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(int $tenantId, int $tokenId, int $actorUserId): void
    {
        $token = PersonalAccessToken::query()
            ->whereKey($tokenId)
            ->where('tokenable_type', (new User)->getMorphClass())
            ->whereIn(
                'tokenable_id',
                User::query()->where('tenant_id', $tenantId)->select('id'),
            )
            ->first();

        if (! $token instanceof PersonalAccessToken) {
            return;
        }

        $id = (int) $token->id;
        $name = $token->name;
        $token->delete();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'api_token.revoked',
            modelType: PersonalAccessToken::class,
            modelId: $id,
            payload: ['id' => $id, 'name' => $name],
        );
    }
}
