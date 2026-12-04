<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\FirmwareRelease;
use App\Models\User;

/** Updates op afstand (OTA): alles alleen voor de technieker van WinProx (superuser). */
class FirmwareReleasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_superuser;
    }

    public function create(User $user): bool
    {
        return $user->is_superuser;
    }

    /** Uitrol starten of stoppen. */
    public function rollout(User $user, FirmwareRelease $release): bool
    {
        return $user->is_superuser;
    }

    /** Noodrem "Alle updates stoppen" aan of uit. */
    public function stopAll(User $user): bool
    {
        return $user->is_superuser;
    }
}
