<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\HardwareDeviceType;
use App\Models\HardwareDevice;
use App\Models\User;

class HardwareDevicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_superuser;
    }

    public function view(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser;
    }

    public function create(User $user): bool
    {
        return $user->is_superuser;
    }

    /** Een verkeerde MAC vervangen: alleen de technieker (superuser). */
    public function correctMac(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser;
    }

    public function flash(User $user): bool
    {
        return $user->is_superuser;
    }

    public function setCameraWifi(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser && $device->type === HardwareDeviceType::Camera;
    }

    public function testCamera(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser && $device->type === HardwareDeviceType::Camera;
    }

    /** "Bluetooth 1 min aan": alleen bij een prikklok, want het scherm zoekt de camera. */
    public function armBluetooth(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser && $device->type === HardwareDeviceType::ClockDisplay;
    }

    /** "Opnieuw proberen" bij een camera die wacht op inschrijving via het scherm. */
    public function retryCameraEnroll(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser && $device->type === HardwareDeviceType::Camera;
    }

    /** Update op afstand terugdraaien ("Terug naar vorige versie"): alleen een prikklok. */
    public function otaRollback(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser && $device->type === HardwareDeviceType::ClockDisplay;
    }

    /** Eén prikklok meteen bijwerken naar de nieuwste goedgekeurde versie ("Nu bijwerken"). */
    public function otaUpdateNow(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser && $device->type === HardwareDeviceType::ClockDisplay;
    }

    /** Testtoestel en eigen tijdvenster voor updates op afstand: alleen een prikklok. */
    public function otaSettings(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser && $device->type === HardwareDeviceType::ClockDisplay;
    }

    /** Box-camera aan een scherm koppelen (of de camera van een scherm vervangen): alleen de technieker. */
    public function assignCamera(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser
            && in_array($device->type, [HardwareDeviceType::ClockDisplay, HardwareDeviceType::Camera], true);
    }

    public function update(User $user, HardwareDevice $device): bool
    {
        return $user->is_superuser;
    }

    /** Tenant-admin mag sticker-S/N van een gekoppeld scherm lezen (geen mutatie). */
    public function viewSerialForTenant(User $user, HardwareDevice $device): bool
    {
        if ($user->is_superuser) {
            return true;
        }

        return $user->tenant_id !== null
            && (int) $device->tenant_id === (int) $user->tenant_id;
    }
}
