<?php

namespace App\Actions\Team;

use App\Models\InternalTeam;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Audit\AuditRecorder;
use App\Support\Team\WorkerDefaultUnit;
use Illuminate\Support\Facades\DB;

/**
 * Voegt een worker (uitvoerder zonder login) toe aan een team. De worker
 * bevestigt later zelf een persoonlijk icoon via de Clock Point-QR.
 */
class CreateWorkerAction
{
    public function __construct(
        private AuditRecorder $audit,
        private SeedWorkerWeekPatternAction $seedWeekPattern,
        private SetWorkerLocationScopeAction $locationScope,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(InternalTeam $team, array $data, ?int $actorUserId = null, ?Worker $actorWorker = null): Worker
    {
        if ($actorWorker !== null) {
            if (! $actorWorker->is_teamleader || ! $actorWorker->is_active) {
                throw new \InvalidArgumentException('not_teamleader');
            }

            if ((int) $actorWorker->internal_team_id !== (int) $team->id) {
                throw new \InvalidArgumentException('wrong_team');
            }
        }

        $tenant = Tenant::query()->findOrFail($team->tenant_id);

        $linkedUserId = isset($data['user_id']) ? (int) $data['user_id'] : null;
        $skipSeatCheck = $linkedUserId !== null
            && User::query()->whereKey($linkedUserId)->where('is_active', true)->exists();

        if (! $skipSeatCheck) {
            $tenant->assertCanAddSeats(1);
        }

        $companyName = self::normalizedCompanyName($data['company_name'] ?? null);
        $isExternal = $companyName !== null || (bool) ($data['is_external'] ?? false);

        return DB::transaction(function () use ($team, $data, $linkedUserId, $companyName, $isExternal, $actorUserId, $actorWorker) {
            $worker = Worker::create([
                'tenant_id' => $team->tenant_id,
                'user_id' => $linkedUserId,
                'internal_team_id' => $team->id,
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'ssin' => self::normalizedSsin($data['ssin'] ?? null),
                'is_external' => $isExternal,
                'company_name' => $companyName,
                'weekly_contract_minutes' => array_key_exists('weekly_contract_minutes', $data)
                    ? $data['weekly_contract_minutes']
                    : Worker::DEFAULT_WEEKLY_CONTRACT_MINUTES,
                'is_active' => true,
                'created_by_worker_id' => $actorWorker?->id,
                'needs_admin_follow_up' => $actorWorker !== null,
            ]);

            [$clocksAll, $locationIds] = self::requestedScope($data, $actorWorker);
            $this->locationScope->handle($worker, $clocksAll, $locationIds, true, $actorUserId);

            $team->loadMissing('translations');
            $defaultUnitId = WorkerDefaultUnit::normalize(
                isset($data['default_unit_id']) ? (int) $data['default_unit_id'] : null,
                (int) $team->tenant_id,
                $worker->assignedLocationIds(),
                $worker->clocksAllLocations(),
            );
            if ($defaultUnitId !== null) {
                $worker->forceFill(['default_unit_id' => $defaultUnitId])->save();
            }

            return $this->finishCreate($worker, $actorUserId, $actorWorker);
        });
    }

    private function finishCreate(Worker $worker, ?int $actorUserId, ?Worker $actorWorker): Worker
    {
        // Expliciet leeg contract ("geen norm") krijgt geen patroon; een
        // contractnorm — al dan niet de standaard 2280 — wel de standaardweek.
        if ($worker->weekly_contract_minutes !== null) {
            $this->seedWeekPattern->handle($worker, $actorUserId);
        }

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $worker->tenant_id,
            action: 'worker.created',
            modelType: Worker::class,
            modelId: (int) $worker->id,
            payload: array_merge(
                [
                    'id' => $worker->id,
                    'internal_team_id' => $worker->internal_team_id,
                    'default_unit_id' => $worker->default_unit_id,
                ],
                $actorWorker !== null ? ['actor_worker_id' => $actorWorker->id] : []
            ),
        );

        return $worker->fresh(['locations', 'defaultUnit']);
    }

    /**
     * Gevraagde scope uit de invoer. Zonder invoer: een ploegleider (portaal)
     * geeft zijn eigen scope door; anders beslist SetWorkerLocationScopeAction
     * de standaard op basis van de gebruiker.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: bool|null, 1: list<int>|null}
     */
    private static function requestedScope(array $data, ?Worker $actorWorker): array
    {
        $clocksAll = array_key_exists('clocks_all_locations', $data)
            ? (bool) $data['clocks_all_locations']
            : null;
        $locationIds = array_key_exists('location_ids', $data)
            ? array_values(array_map('intval', (array) ($data['location_ids'] ?? [])))
            : null;

        if ($clocksAll === null && $locationIds === null && $actorWorker !== null) {
            $leaderIds = $actorWorker->assignedLocationIds();

            return $actorWorker->clocksAllLocations() || $leaderIds === []
                ? [true, []]
                : [false, $leaderIds];
        }

        return [$clocksAll, $locationIds];
    }

    private static function normalizedCompanyName(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function normalizedSsin(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';

        return strlen($digits) === 11 ? $digits : null;
    }
}
