<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Enums\OtaDeviceFilter;
use App\Models\FirmwareRelease;
use App\Models\HardwareDevice;
use App\Support\Ota\OtaSchedule;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Lijst van prikklokken op "Updates op afstand", alleen op vraag: gefilterd (teller),
 * zoeken op serienummer, MAC of organisatie, gepagineerd in de database.
 * Per prikklok op de pagina: "wacht al N nachten" en of "Nu bijwerken" kan (vaste queries).
 */
final class ListOtaDevicesAction
{
    public const PER_PAGE = 25;

    public function __construct(
        private ListLatestApprovedFirmwareAction $latest,
        private ResolveFirmwareNowAction $resolveNow,
    ) {}

    /**
     * @return array{
     *     devices: LengthAwarePaginator<int, HardwareDevice>,
     *     nights: array<int, int>,
     *     offline: array<int, true>,
     *     updateNow: array<int, array{release: ?FirmwareRelease, reason: ?string}>
     * }
     */
    public function handle(OtaDeviceFilter $filter, string $search = '', string $pageName = 'page', int $perPage = self::PER_PAGE): array
    {
        $latest = array_map(fn (FirmwareRelease $r): string => $r->version, $this->latest->handle());

        $query = HardwareDevice::query()
            ->otaClocks()
            ->otaFilter($filter, $latest)
            ->with(['tenant:id,name', 'otaRollout.release'])
            ->orderByDesc('is_test_device')
            ->orderBy('serial_number');

        $search = trim($search);
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(fn ($q) => $q->where('serial_number', 'like', $like)
                ->orWhere('mac', 'like', $like)
                ->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', $like)));
        }

        $devices = $query->paginate($perPage, ['*'], $pageName);

        // "Wacht al N nachten": de update staat klaar, maar de prikklok draait ze nog niet.
        $now = now();
        $nights = [];
        $offline = [];
        foreach ($devices->getCollection() as $device) {
            $rollout = $device->otaRollout;
            if ($rollout === null || ! $rollout->isActive() || $device->firmware_version === $rollout->release?->version) {
                continue;
            }
            // Offline: ze wacht niet op een nacht maar op een ping; ze krijgt de update zodra ze terug is.
            if ($device->last_ping_at === null || $device->pingStale()) {
                $offline[$device->id] = true;

                continue;
            }
            $from = OtaSchedule::windowFor($device, $rollout)['from'];
            $nights[$device->id] = OtaSchedule::nightsWaiting($device->ota_offered_at, $now, $from);
        }

        return [
            'devices' => $devices,
            'nights' => $nights,
            'offline' => $offline,
            'updateNow' => $this->resolveNow->handle($devices->getCollection()),
        ];
    }
}
