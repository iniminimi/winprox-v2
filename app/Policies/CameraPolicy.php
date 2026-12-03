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
        return $this->canBrowse($user);
    }

    /** Beelden bekijken, locatiegebonden. Beheer altijd; een medewerker alleen als de organisatie dat aanzet. */
    public function viewPhotos(User $user, Camera $camera): bool
    {
        return $this->canBrowse($user)
            && $this->sameTenant($camera->tenant_id)
            && $this->placeAllowed($user, $camera);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, Camera $camera): bool
    {
        return $this->canManage($user)
            && $this->sameTenant($camera->tenant_id)
            && $this->placeAllowed($user, $camera);
    }

    /**
     * Een camera met eigen sleutel (in de doos) vervangen of loskoppelen: alleen een
     * technieker van WinProx. WinProx kent geen aparte techniekerrol; dat is de
     * superuser, in de context van de tenant. Een tenantbeheerder mag dit niet.
     */
    public function replace(User $user, Camera $camera): bool
    {
        return (bool) $user->is_superuser
            && $this->update($user, $camera);
    }

    /** Loskoppelen: een box-camera alleen door de technieker, een oude camera (koppelcode) door de beheerder. */
    public function unlink(User $user, Camera $camera): bool
    {
        return $camera->isBox()
            ? $this->replace($user, $camera)
            : $this->update($user, $camera);
    }

    public function view(User $user, CameraPhoto $photo): bool
    {
        $photo->loadMissing('camera');

        return $photo->camera !== null
            && $this->viewPhotos($user, $photo->camera);
    }

    /** Foto's van de camera in de doos: alleen een beheerder van de tenant, geen superuser. */
    public function requestPhotos(User $user, Camera $camera): bool
    {
        return $user->isAdmin()
            && $this->update($user, $camera);
    }

    private function canManage(User $user): bool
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

    private function canBrowse(User $user): bool
    {
        if ($this->canManage($user)) {
            return true;
        }

        $tenant = $this->tenant($user);

        return $tenant !== null
            && $tenant->cameraPhotosStaffEnabled()
            && $user->isEmployee();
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
