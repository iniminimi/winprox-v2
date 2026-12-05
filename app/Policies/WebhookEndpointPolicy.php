<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Support\Platform\SupportTenantContext;
use App\Support\Tenancy;

class WebhookEndpointPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->apiTenantId($user) !== null;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, WebhookEndpoint $endpoint): bool
    {
        $tenantId = $this->apiTenantId($user);

        return $tenantId !== null && (int) $endpoint->tenant_id === $tenantId;
    }

    public function delete(User $user, WebhookEndpoint $endpoint): bool
    {
        return $this->update($user, $endpoint);
    }

    public function manageApiTokens(User $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Alleen een platform-superuser, in de supportweergave van een organisatie met API-toegang.
     */
    private function apiTenantId(User $user): ?int
    {
        if (! $user->is_superuser || $user->tenant_id !== null || ! SupportTenantContext::isActive()) {
            return null;
        }

        $tenantId = SupportTenantContext::activeTenantId();
        if ($tenantId === null) {
            return null;
        }

        $scoped = Tenancy::id();
        if ($scoped !== null && $scoped !== $tenantId) {
            return null;
        }

        $tenant = Tenant::query()->find($tenantId);

        return $tenant !== null && $tenant->hasApiAccess() ? $tenantId : null;
    }
}
