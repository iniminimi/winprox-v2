<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Camera;
use App\Models\CameraPhoto;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Checkmate\CheckmateMode;
use App\Support\Tenancy;

class CameraPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->allowed($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Camera $camera): bool
    {
        return $this->viewAny($user)
            && $this->sameTenant($camera->tenant_id)
            && $this->placeAllowed($user, $camera);
    }

    public function view(User $user, CameraPhoto $photo): bool
    {
        $photo->loadMissing('camera');

        return $this->viewAny($user)
            && $this->sameTenant($photo->tenant_id)
            && $photo->camera !== null
            && $this->placeAllowed($user, $photo->camera)
            && ($photo->camera->clock_point_id === null || $user->isAdmin());
    }

    /** Foto's van de camera in de doos: alleen een beheerder van de tenant, geen superuser. */
    public function requestPhotos(User $user, Camera $camera): bool
    {
        return $user->isAdmin()
            && $this->update($user, $camera);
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

        return $user->isAdmin();
    }

    private function placeAllowed(User $user, Camera $camera): bool
    {
        $camera->loadMissing(['unit', 'clockPoint']);
        $locationId = $camera->unit?->location_id ?? $camera->clockPoint?->location_id;

        return $locationId !== null
            ? $user->canAccessLocation((int) $locationId)
            : $user->accessibleLocationIds() === null;
    }

    private function sameTenant(int $tenantId): bool
    {
        $current = Tenancy::id();

        return $current !== null && (int) $current === $tenantId;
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
