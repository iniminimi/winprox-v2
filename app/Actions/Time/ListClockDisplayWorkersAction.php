<?php

namespace App\Actions\Time;

use App\Enums\WorkShiftStatus;
use App\Models\ClockPoint;
use App\Models\Worker;
use App\Models\WorkShift;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Workers die het klokscherm in de lettertrie mag tonen: actief en
 * toegelaten op de locatie van dit Clock Point (zelfde regels als
 * Worker::canClockAt). `has_pin` bepaalt of het scherm een PIN vraagt
 * of er één laat instellen. `presence` + `can_break` sturen de
 * keuze Pauze/Uitklokken op het scherm. Minimale payload — PIN-hashes
 * verlaten de server nooit.
 */
class ListClockDisplayWorkersAction
{
    /**
     * @return Collection<int, array{id: int, first_name: string, last_name: string, has_pin: bool, photo_url: ?string, photo_rev: ?string, presence: string, can_break: bool}>
     */
    public function handle(ClockPoint $clockPoint): Collection
    {
        $workers = $this->scopedQuery($clockPoint)
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name', 'clock_pin_hash', 'photo_path']);

        $openByWorker = WorkShift::query()
            ->whereIn('worker_id', $workers->modelKeys())
            ->where('status', WorkShiftStatus::Open)
            ->with(['openBreak', 'breaks'])
            ->get()
            ->keyBy('worker_id');

        return $workers->map(function (Worker $w) use ($openByWorker) {
            $shift = $openByWorker->get($w->id);
            $presence = 'out';
            $canBreak = false;
            if ($shift instanceof WorkShift) {
                if ($shift->isOnBreak()) {
                    $presence = 'break';
                } else {
                    $presence = 'in';
                    $canBreak = $shift->breaks->isEmpty();
                }
            }

            return [
                'id' => (int) $w->id,
                'first_name' => (string) $w->first_name,
                'last_name' => (string) $w->last_name,
                'has_pin' => $w->hasClockPin(),
                // Verouderd: publiek pad zonder sleutel, enkel voor oudere
                // firmware. Nieuwe firmware haalt workers/{id}/photo met
                // de klok-sleutel en cachet op photo_rev.
                'photo_url' => $w->photoPublicUrl(),
                'photo_rev' => self::photoRev($w->photo_path),
                'presence' => $presence,
                'can_break' => $canBreak,
            ];
        });
    }

    /**
     * Workers die dit Clock Point mag tonen (actief, eigen tenant, locatie-
     * scope zoals canClockAt). Ook gebruikt door de foto-route, zodat lijst
     * en foto exact dezelfde scope delen.
     *
     * @return Builder<Worker>
     */
    public function scopedQuery(ClockPoint $clockPoint): Builder
    {
        $tenant = $clockPoint->tenant;
        $locationId = $clockPoint->location_id !== null ? (int) $clockPoint->location_id : null;

        $query = Worker::query()
            ->where('workers.tenant_id', (int) $clockPoint->tenant_id)
            ->where('is_active', true);

        // Locatiescope zoals canClockAt: checkmate-tenants en punten zonder
        // locatie zijn tenant-breed; anders: pivot-gekoppeld aan deze locatie,
        // géén locatie gekoppeld (toegelaten overal), of team klokt overal.
        if ($locationId !== null && ! ($tenant !== null && $tenant->checkmateMode())) {
            $query->where(function ($q) use ($locationId) {
                $q->whereDoesntHave('locations')
                    ->orWhereHas('locations', fn ($l) => $l->where('locations.id', $locationId))
                    ->orWhereHas('team', fn ($t) => $t->where('clocks_all_locations', true));
            });
        }

        return $query;
    }

    /**
     * Korte versie van de foto (8 hex): het pad is willekeurig per upload,
     * dus een nieuwe foto geeft een nieuwe rev. null zonder foto.
     */
    public static function photoRev(?string $photoPath): ?string
    {
        if (! is_string($photoPath) || $photoPath === '') {
            return null;
        }

        return substr(hash('sha256', $photoPath), 0, 8);
    }
}
