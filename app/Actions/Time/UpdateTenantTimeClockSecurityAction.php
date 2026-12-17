<?php

namespace App\Actions\Time;

use App\Enums\WorkerLockoutRelease;
use App\Models\Tenant;
use App\Support\Audit\AuditRecorder;
use App\Support\Time\TimeModuleAccess;
use InvalidArgumentException;

class UpdateTenantTimeClockSecurityAction
{
    public function __construct(private AuditRecorder $audit) {}

    /**
     * @param  array{time_require_worker_pin?: bool, time_worker_passkeys?: bool, time_gps_on_clock?: bool, time_gps_visits?: bool, time_gps_visit_radius_meters?: int|null, time_evacuation_list?: bool, time_backoffice_clock?: bool, time_team_roster?: bool, time_roster_enabled?: bool, time_allow_external_workers?: bool, time_clock_reminders?: bool, time_clock_reminder_minutes?: int, worker_lockout_release_minutes?: int}  $data
     */
    public function handle(Tenant $tenant, int $tenantId, array $data, ?int $actorUserId): Tenant
    {
        if ((int) $tenant->id !== $tenantId) {
            throw new InvalidArgumentException('tenant_mismatch');
        }

        if (! TimeModuleAccess::tenantHasModule($tenant)) {
            throw new InvalidArgumentException('time_module_disabled');
        }

        $requirePin = (bool) ($data['time_require_worker_pin'] ?? false);
        $gpsOnClock = (bool) ($data['time_gps_on_clock'] ?? false);
        $gpsVisits = (bool) ($data['time_gps_visits'] ?? false);
        $evacuationList = (bool) ($data['time_evacuation_list'] ?? false);
        $backofficeClock = array_key_exists('time_backoffice_clock', $data)
            ? (bool) $data['time_backoffice_clock']
            : (bool) $tenant->time_backoffice_clock;
        $teamRoster = array_key_exists('time_team_roster', $data)
            ? (bool) $data['time_team_roster']
            : (bool) ($tenant->time_team_roster ?? true);
        $rosterEnabled = $tenant->checkmateMode()
            ? false
            : (array_key_exists('time_roster_enabled', $data)
                ? (bool) $data['time_roster_enabled']
                : (bool) ($tenant->time_roster_enabled ?? true));
        $allowExternalWorkers = array_key_exists('time_allow_external_workers', $data)
            ? (bool) $data['time_allow_external_workers']
            : (bool) $tenant->time_allow_external_workers;
        $clockReminders = array_key_exists('time_clock_reminders', $data)
            ? (bool) $data['time_clock_reminders']
            : (bool) ($tenant->time_clock_reminders ?? true);
        $clockReminderMinutes = array_key_exists('time_clock_reminder_minutes', $data)
            ? min(60, max(1, (int) $data['time_clock_reminder_minutes']))
            : $tenant->clockReminderMinutes();
        $lockoutRelease = array_key_exists('worker_lockout_release_minutes', $data)
            ? (WorkerLockoutRelease::tryFrom((int) $data['worker_lockout_release_minutes']) ?? $tenant->workerLockoutRelease())
            : $tenant->workerLockoutRelease();
        $radius = $data['time_gps_visit_radius_meters'] ?? null;
        $radius = $radius === null || $radius === '' ? null : (int) $radius;
        if ($radius !== null && $radius < 10) {
            $radius = 10;
        }
        if ($radius !== null && $radius > 2000) {
            $radius = 2000;
        }

        $tenant->update([
            'time_require_worker_pin' => $requirePin,
            'time_worker_passkeys' => (bool) ($data['time_worker_passkeys'] ?? $tenant->time_worker_passkeys),
            'time_gps_on_clock' => $gpsOnClock,
            'time_gps_visits' => $gpsVisits,
            'time_gps_visit_radius_meters' => $radius,
            'time_evacuation_list' => $evacuationList,
            'time_backoffice_clock' => $backofficeClock,
            'time_team_roster' => $teamRoster,
            'time_roster_enabled' => $rosterEnabled,
            'time_allow_external_workers' => $allowExternalWorkers,
            'time_clock_reminders' => $clockReminders,
            'time_clock_reminder_minutes' => $clockReminderMinutes,
            'worker_lockout_release_minutes' => $lockoutRelease->value,
        ]);

        $fresh = $tenant->fresh();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->id,
            action: 'tenant.time_clock_security_updated',
            modelType: Tenant::class,
            modelId: (int) $fresh->id,
            payload: [
                'time_require_worker_pin' => $requirePin,
                'time_worker_passkeys' => (bool) $fresh->time_worker_passkeys,
                'time_gps_on_clock' => $gpsOnClock,
                'time_gps_visits' => $gpsVisits,
                'time_gps_visit_radius_meters' => $radius,
                'time_evacuation_list' => $evacuationList,
                'time_backoffice_clock' => $backofficeClock,
                'time_team_roster' => $teamRoster,
                'time_roster_enabled' => $rosterEnabled,
                'time_allow_external_workers' => $allowExternalWorkers,
                'time_clock_reminders' => $clockReminders,
                'time_clock_reminder_minutes' => $clockReminderMinutes,
                'worker_lockout_release_minutes' => $lockoutRelease->value,
            ],
        );

        return $fresh;
    }
}
