<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Screen;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Checkmate\CheckmateMode;
use App\Support\Tenancy;

class ScreenPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allowed($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Screen $screen): bool
    {
        return $this->viewAny($user) && $this->sameTenant($screen) && $this->placeAllowed($user, $screen);
    }

    private function allowed(User $user): bool
    {
        $tenant = $this->tenant($user);
        if ($tenant === null || CheckmateMode::isActive($tenant)) {
            return false;
        }

        if ($user->is_superuser && Tenancy::id() !== null) {
            return true;
        }

        return $user->isAdmin() || ($user->isEmployee() && $tenant->employeesMayManageScreens());
    }

    private function placeAllowed(User $user, Screen $screen): bool
    {
        $screen->loadMissing(['unit', 'clockPoint']);

        if ($screen->clock_point_id !== null) {
            $locationId = $screen->clockPoint?->location_id;

            return $locationId !== null
                ? $user->canAccessLocation((int) $locationId)
                : $user->accessibleLocationIds() === null;
        }

        if ($screen->unit_id !== null) {
            $locationId = $screen->unit?->location_id;

            return $locationId !== null
                ? $user->canAccessLocation((int) $locationId)
                : $user->accessibleLocationIds() === null;
        }

        return $user->accessibleLocationIds() === null;
    }

    private function sameTenant(Screen $screen): bool
    {
        $tenantId = Tenancy::id();

        return $tenantId !== null && (int) $screen->tenant_id === (int) $tenantId;
    }

    private function tenant(User $user): ?Tenant
    {
        $tenantId = Tenancy::id() ?? $user->tenant_id;

        if ($tenantId === null) {
            return null;
        }

        return Tenant::query()->find($tenantId);
    }
}
