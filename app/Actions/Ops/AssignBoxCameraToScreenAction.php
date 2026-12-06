<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Actions\Audit\LogAuditAction;
use App\Actions\Cameras\UnlinkCameraAction;
use App\Enums\HardwareDeviceType;
use App\Models\Camera;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Technieker (superuser) in Platform > Toestellen: deze camera hoort bij dat scherm.
 * Hangt ze al aan een ander scherm, dan wordt ze daar eerst losgekoppeld (sleutel weg).
 * De camera die op het gekozen scherm hangt, wordt ook losgekoppeld, en de nieuwe
 * wordt op MAC klaargezet. De volgende ping vraagt dan om een camera; alleen die MAC
 * kan zich inschrijven. Bluetooth van het scherm gaat een minuut aan.
 */
final class AssignBoxCameraToScreenAction
{
    public function __construct(
        private ResolveScreenCameraPlacesAction $places,
        private UnlinkCameraAction $unlink,
        private ArmHardwareBluetoothAction $arm,
        private LogAuditAction $audit,
    ) {}

    /**
     * @return array{label: string, replaced_mac: ?string}
     */
    public function handle(HardwareDevice $camera, HardwareDevice $screen, int $actorUserId): array
    {
        if ($camera->type !== HardwareDeviceType::Camera) {
            throw new InvalidArgumentException('assign_not_camera');
        }
        if ($screen->type !== HardwareDeviceType::ClockDisplay) {
            throw new InvalidArgumentException('assign_not_screen');
        }
        $mac = HardwareMac::normalize($camera->mac);
        if (! HardwareMac::isValid($mac)) {
            throw new InvalidArgumentException('assign_camera_mac_missing');
        }

        $found = $this->places->handle([$screen])[(int) $screen->id] ?? null;
        if ($found === null) {
            throw new InvalidArgumentException('assign_screen_unlinked');
        }
        $place = $found['place'];
        $column = $found['column'];

        $replaced = DB::transaction(function () use ($place, $column, $mac, $actorUserId) {
            // Elders gekoppeld: die plek losmaken, anders weigert de inschrijving
            // omdat de sleutel nog aan het vorige scherm hangt.
            $elsewhere = Camera::query()
                ->withoutGlobalScopes()
                ->whereIn('device_hint', HardwareMac::hintVariants($mac))
                ->whereNotNull('paired_at')
                ->whereNotNull('token_hash')
                ->where(fn ($q) => $q->whereNull($column)->orWhere($column, '!=', $place->id))
                ->lockForUpdate()
                ->get();
            foreach ($elsewhere as $other) {
                $this->unlink->handle($other, (int) $other->tenant_id, $actorUserId);
            }

            $existing = Camera::query()
                ->withoutGlobalScopes()
                ->where($column, $place->id)
                ->lockForUpdate()
                ->first();

            // Dezelfde camera opnieuw (bv. na een reset van de camera): ook loskoppelen en
            // op dezelfde MAC klaarzetten, zodat het scherm ze opnieuw inschrijft.
            $replaced = null;
            if ($existing !== null && $existing->isLinked()) {
                $replaced = $existing->device_hint;
                $this->unlink->handle($existing, (int) $existing->tenant_id, $actorUserId);
            }

            // Eén camera wordt maar op één plek verwacht.
            Camera::query()
                ->withoutGlobalScopes()
                ->where('expected_mac', $mac)
                ->when($existing !== null, fn ($q) => $q->whereKeyNot($existing->id))
                ->update(['expected_mac' => null]);

            $row = $existing ?? new Camera;
            $row->tenant_id = $place->tenant_id;
            $row->{$column} = $place->id;
            $row->expected_mac = $mac;
            $row->save();

            return $replaced;
        });

        $this->arm->handle($screen, $actorUserId);

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: (int) $place->tenant_id,
            action: 'hardware_device.camera_assigned',
            modelType: HardwareDevice::class,
            modelId: (int) $camera->id,
            payload: [
                'camera_serial' => $camera->serial_number,
                'camera_mac' => $mac,
                'screen_serial' => $screen->serial_number,
                'screen_mac' => HardwareMac::normalize($screen->mac),
                $column => (int) $place->id,
                'replaced_mac' => $replaced,
            ],
        );

        return [
            'label' => $found['label'],
            'replaced_mac' => $replaced,
        ];
    }
}
