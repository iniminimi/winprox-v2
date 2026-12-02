<?php

namespace App\Actions\Team;

use App\Models\TeamAnnouncement;
use App\Models\TeamDocument;
use App\Models\Worker;
use App\Support\Audit\AuditRecorder;
use App\Support\Team\WorkerDefaultUnit;
use Illuminate\Support\Facades\DB;

class UpdateWorkerAction
{
    public function __construct(
        private AuditRecorder $audit,
        private SetWorkerLocationScopeAction $locationScope,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Worker $worker, array $data, ?int $actorUserId = null): Worker
    {
        return DB::transaction(fn () => $this->apply($worker, $data, $actorUserId));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function apply(Worker $worker, array $data, ?int $actorUserId): Worker
    {
        $companyName = self::normalizedCompanyName($data['company_name'] ?? null);
        $isExternal = $companyName !== null || (bool) ($data['is_external'] ?? false);

        $updates = [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'is_external' => $isExternal,
            'company_name' => $companyName,
            'needs_admin_follow_up' => false,
        ];

        if (array_key_exists('weekly_contract_minutes', $data)) {
            $updates['weekly_contract_minutes'] = $data['weekly_contract_minutes'];
        }

        if (array_key_exists('ssin', $data)) {
            $updates['ssin'] = self::normalizedSsin($data['ssin'] ?? null);
        }

        $teamChanged = array_key_exists('internal_team_id', $data)
            && (int) $data['internal_team_id'] !== (int) $worker->internal_team_id;
        if ($teamChanged) {
            $updates['internal_team_id'] = (int) $data['internal_team_id'];
            $worker->internal_team_id = (int) $data['internal_team_id'];
            $worker->unsetRelation('team');
        }

        $scopeChanged = array_key_exists('location_ids', $data) || array_key_exists('clocks_all_locations', $data);
        if ($scopeChanged) {
            $this->locationScope->handle(
                $worker,
                array_key_exists('clocks_all_locations', $data) ? (bool) $data['clocks_all_locations'] : null,
                array_key_exists('location_ids', $data)
                    ? array_values(array_map('intval', (array) ($data['location_ids'] ?? [])))
                    : null,
                false,
                $actorUserId,
            );
            $worker->unsetRelation('locations');
        }

        if (array_key_exists('default_unit_id', $data) || $scopeChanged || $teamChanged) {
            $worker->loadMissing(['team', 'locations']);
            $locationIds = $worker->locations->pluck('id')->map(fn ($id) => (int) $id)->all();
            $rawDefault = array_key_exists('default_unit_id', $data)
                ? $data['default_unit_id']
                : $worker->default_unit_id;
            $updates['default_unit_id'] = WorkerDefaultUnit::normalize(
                $rawDefault !== null && $rawDefault !== '' ? (int) $rawDefault : null,
                (int) $worker->tenant_id,
                $locationIds,
                $worker->clocksAllLocations(),
            );
        }

        $worker->update($updates);

        if ($teamChanged) {
            TeamDocument::query()->where('worker_id', $worker->id)->update([
                'internal_team_id' => (int) $worker->internal_team_id,
            ]);
            TeamAnnouncement::query()->where('worker_id', $worker->id)->update([
                'internal_team_id' => (int) $worker->internal_team_id,
            ]);
        }

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $worker->tenant_id,
            action: 'worker.updated',
            modelType: Worker::class,
            modelId: (int) $worker->id,
            payload: [
                'id' => $worker->id,
                'internal_team_id' => $worker->internal_team_id,
                'default_unit_id' => $worker->default_unit_id,
                'weekly_contract_minutes' => $worker->weekly_contract_minutes,
                'clocks_all_locations' => (bool) $worker->clocks_all_locations,
            ],
        );

        return $worker->fresh(['locations', 'defaultUnit']);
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
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', (string) $value) ?? '';

        return strlen($digits) === 11 ? $digits : null;
    }
}
