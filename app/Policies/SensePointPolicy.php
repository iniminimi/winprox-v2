<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SensePoint;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Checkmate\CheckmateMode;
use App\Support\Tenancy;

class SensePointPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allowed($user, fn (Tenant $tenant): bool => $tenant->employeesMayViewSense());
    }

    public function view(User $user, SensePoint $point): bool
    {
        return $this->viewAny($user) && $this->sameTenant($point) && $this->placeAllowed($user, $point);
    }

    public function create(User $user): bool
    {
        return $this->allowed($user, fn (Tenant $tenant): bool => $tenant->employeesMayManageScreens());
    }

    public function update(User $user, SensePoint $point): bool
    {
        return $this->create($user) && $this->sameTenant($point) && $this->placeAllowed($user, $point);
    }

    public function delete(User $user, SensePoint $point): bool
    {
        return $this->update($user, $point);
    }

    /** Beheer altijd; een medewerker alleen als de organisatie dat aanzet. */
    private function allowed(User $user, \Closure $employeeAllowed): bool
    {
        $tenant = $this->tenant($user);
        if ($tenant === null || CheckmateMode::isActive($tenant)) {
            return false;
        }

        if ($user->is_superuser && Tenancy::id() !== null) {
            return true;
        }

        return $user->isAdmin() || ($user->isEmployee() && $employeeAllowed($tenant));
    }

    private function placeAllowed(User $user, SensePoint $point): bool
    {
        $point->loadMissing(['unit', 'screen.clockPoint']);
        $locationId = $point->unit?->location_id ?? $point->screen?->clockPoint?->location_id;

        return $locationId !== null
            ? $user->canAccessLocation((int) $locationId)
            : $user->accessibleLocationIds() === null;
    }

    private function sameTenant(SensePoint $point): bool
    {
        $tenantId = Tenancy::id();

        return $tenantId !== null && (int) $point->tenant_id === (int) $tenantId;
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
