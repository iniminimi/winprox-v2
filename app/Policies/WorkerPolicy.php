<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Worker;
use App\Support\Platform\SuperuserTenantAccess;
use App\Support\Time\TimeModuleAccess;

class WorkerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_superuser || $user->tenant_id !== null;
    }

    public function view(User $user, Worker $worker): bool
    {
        return SuperuserTenantAccess::canAccessTenant($user, (int) $worker->tenant_id)
            && $worker->isVisibleTo($user);
    }

    public function update(User $user, Worker $worker): bool
    {
        return $this->view($user, $worker)
            && ($user->isAdmin() || $user->isEmployee());
    }

    /**
     * Ijkpunten van het overurensaldo (start uurregistratie, uitbetaling,
     * correctie): beheerder of medewerker die de uitvoerder ziet, met uurrooster.
     */
    public function manageBalanceAny(User $user): bool
    {
        return $user->tenant_id !== null
            && TimeModuleAccess::rosterEnabledForTenantId((int) $user->tenant_id)
            && ($user->isAdmin() || $user->isEmployee());
    }

    public function manageBalance(User $user, Worker $worker): bool
    {
        return TimeModuleAccess::rosterEnabledForTenantId((int) $worker->tenant_id)
            && $this->update($user, $worker);
    }

    /**
     * "Overal inklokken" aan- of uitzetten: alleen wie niet tot vestigingen
     * beperkt is. SetWorkerLocationScopeAction dwingt dit ook af.
     */
    public function changeClocksAllLocations(User $user): bool
    {
        return $user->accessibleLocationIds() === null;
    }

    public function clearClockDevice(User $user, Worker $worker): bool
    {
        return $this->update($user, $worker);
    }

    public function clearClockPin(User $user, Worker $worker): bool
    {
        return $this->update($user, $worker);
    }

    public function clearWorkerPasskeys(User $user, Worker $worker): bool
    {
        return $this->update($user, $worker);
    }

    /** Beginschermtegel "GSM vrijgeven": beheerder of medewerker van de tenant. */
    public function releasePhoneAny(User $user): bool
    {
        return $user->tenant_id !== null && ($user->isAdmin() || $user->isEmployee());
    }

    /**
     * Gsm, pincode en passkey in één klik: dezelfde rechten als de losse
     * knoppen in het uitvoerdersvenster (team bewerken + uitvoerder bewerken).
     */
    public function releasePhone(User $user, Worker $worker): bool
    {
        return $worker->team !== null
            && $user->can('update', $worker->team)
            && $this->clearClockDevice($user, $worker)
            && $this->clearClockPin($user, $worker)
            && $this->clearWorkerPasskeys($user, $worker);
    }

    /** Beginschermtegel "Ontgrendelen": zelfde kring als "GSM vrijgeven". */
    public function unlockAny(User $user): bool
    {
        return $this->releasePhoneAny($user);
    }

    /**
     * Alleen de blokkade opheffen: dezelfde rechten als de knoppen in het
     * uitvoerdersvenster (team bewerken + uitvoerder bewerken).
     */
    public function unlock(User $user, Worker $worker): bool
    {
        return $worker->team !== null
            && $user->can('update', $worker->team)
            && $this->update($user, $worker);
    }
}
