<?php

namespace App\Actions\Messages;

use App\Data\Messages\MessageParticipant;
use App\Enums\MessageContactScope;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Wie mag deze deelnemer aanschrijven (Berichten v1)?
 *
 * - Bereik "organisatie": alle actieve uitvoerders en backofficemedewerkers.
 * - Bereik "locatie" (standaard): wie minstens één vestiging deelt, met de
 *   bestaande regels: overal inklokken / alle locaties telt als overal.
 *   Teamgenoten van een uitvoerder mag je altijd aanschrijven.
 *
 * De regel is symmetrisch: mag A naar B schrijven, dan ook B naar A, zodat
 * antwoorden altijd lukt zolang beiden actief zijn. Nooit de superuser,
 * nooit jezelf, nooit gedeactiveerde personen.
 */
class ListMessageContactsAction
{
    /**
     * @return array{workers: Collection<int, Worker>, users: Collection<int, User>}
     */
    public function handle(Tenant $tenant, MessageParticipant $actor, ?MessageParticipant $only = null): array
    {
        $empty = ['workers' => collect(), 'users' => collect()];
        $tenantId = (int) $tenant->id;
        $tenantWide = $tenant->messagesContactScope() === MessageContactScope::Tenant;

        if ($actor->isWorker()) {
            $worker = Worker::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->whereKey($actor->id)->first();
            if ($worker === null) {
                return $empty;
            }

            $allowed = $tenantWide || $worker->clocksAllLocations() ? null : $worker->assignedLocationIds();
            $teamId = $worker->internal_team_id !== null ? (int) $worker->internal_team_id : null;
        } else {
            $user = User::query()->where('tenant_id', $tenantId)->whereKey($actor->id)->first();
            if ($user === null) {
                return $empty;
            }

            $allowed = $tenantWide ? null : $user->accessibleLocationIds();
            $teamId = null;
        }

        $workers = $this->workerQuery($tenantId, $allowed, $teamId);
        $users = $this->userQuery($tenantId, $allowed);

        if ($actor->isWorker()) {
            $workers->whereKeyNot($actor->id);
        } else {
            $users->whereKeyNot($actor->id);
        }

        if ($only !== null) {
            if ($only->isWorker()) {
                $workers->whereKey($only->id);
                $users->whereRaw('1 = 0');
            } else {
                $users->whereKey($only->id);
                $workers->whereRaw('1 = 0');
            }
        }

        return [
            'workers' => $workers->orderBy('first_name')->orderBy('last_name')->get(),
            'users' => $users->orderBy('name')->get(),
        ];
    }

    /**
     * @param  list<int>|null  $allowed
     * @return Builder<Worker>
     */
    private function workerQuery(int $tenantId, ?array $allowed, ?int $teamId): Builder
    {
        $query = Worker::query()
            ->withoutGlobalScopes()
            ->where('workers.tenant_id', $tenantId)
            ->where('workers.is_active', true);

        if ($allowed === null) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($allowed, $teamId) {
            $inner->where(fn (Builder $q) => $q->visibleForLocations($allowed));
            if ($teamId !== null) {
                $inner->orWhere('workers.internal_team_id', $teamId);
            }
        });
    }

    /**
     * Zelfde regel als User::accessibleLocationIds(), maar in de database:
     * beheerder = alle locaties; gekoppelde locaties gaan voor; geen
     * koppeling + vlag "alle locaties" = alle locaties.
     *
     * @param  list<int>|null  $allowed
     * @return Builder<User>
     */
    private function userQuery(int $tenantId, ?array $allowed): Builder
    {
        $query = User::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->where('is_superuser', false);

        if ($allowed === null) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($allowed) {
            $inner->where('role', User::ROLE_ADMIN)
                ->orWhereHas('locations', fn (Builder $locations) => $locations->whereIn('locations.id', $allowed))
                ->orWhere(fn (Builder $q) => $q->whereDoesntHave('locations')->where('sees_all_locations', true));
        });
    }
}
