<?php

namespace App\Actions\Time;

use App\Actions\Notifications\CreateNotificationAction;
use App\Actions\Notifications\SendWorkerPushAction;
use App\Enums\AbsenceRequestStatus;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Enums\WorkerNotificationType;
use App\Models\AbsenceRequest;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkShift;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Eén push per gepubliceerd werkblok wanneer de uitvoerder de ingestelde marge
 * (standaard 5 minuten) na de geplande start nog niet ingeklokt is. Bij glijtijd
 * telt het einde van het inklokvenster. Niet bij verlof of ziekte, niet als de
 * organisatie of de uitvoerder het uitzette, en niet meer na het einde van het blok.
 */
class RemindMissedClockInsAction
{
    public function __construct(
        private SendWorkerPushAction $send,
        private CreateNotificationAction $createNotification,
    ) {}

    public function handle(?Carbon $now = null): int
    {
        // Een deploy zet de code live vóór de migratie: zonder de kolommen slaat de cron over.
        if (! Schema::hasColumn('tenants', 'time_clock_reminders') || ! Schema::hasColumn('workers', 'clock_reminders')) {
            return 0;
        }
        $now = ($now ?? now())->copy();
        $sent = 0;

        Tenant::query()
            ->where('has_time_module', true)
            ->where('time_clock_reminders', true)
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($now, &$sent): void {
                if (! $tenant->clockRemindersEnabled()) {
                    return;
                }

                Tenancy::actAs($tenant->id);
                $margin = $tenant->clockReminderMinutes();

                $plans = PlannedShift::query()
                    ->whereNotNull('worker_id')
                    ->whereNotNull('start_time')
                    ->whereNotNull('end_time')
                    ->whereDate('work_date', '>=', $now->copy()->subDay()->toDateString())
                    ->whereDate('work_date', '<=', $now->toDateString())
                    ->where('status', PlannedShiftStatus::Published)
                    ->where('kind', ShiftTypeKind::Work)
                    ->whereHas('worker', fn ($query) => $query
                        ->where('is_active', true)
                        ->where('clock_reminders', true)
                        ->whereNotNull('clock_device_id'))
                    ->orderBy('id')
                    ->get();

                foreach ($plans as $plan) {
                    if ($this->remind($tenant, $plan, $now, $margin)) {
                        $sent++;
                    }
                }
            });

        Tenancy::forget();

        return $sent;
    }

    private function remind(Tenant $tenant, PlannedShift $plan, Carbon $now, int $margin): bool
    {
        $day = Carbon::parse($plan->work_date)->startOfDay();
        $startMinutes = ShiftType::timeToMinutes((string) $plan->start_time);
        $endMinutes = ShiftType::timeToMinutes((string) $plan->end_time);
        $start = $day->copy()->addMinutes($startMinutes);
        $end = $day->copy()->addMinutes($endMinutes);
        if ($endMinutes <= $startMinutes) {
            $end->addDay();
        }

        $deadline = $plan->hasGlide()
            ? $day->copy()->addMinutes(ShiftType::timeToMinutes((string) $plan->glide_in_end))
            : $start->copy()->addMinutes($margin);
        if ($deadline->lessThan($start)) {
            $deadline->addDay();
        }

        if ($now->lt($deadline) || $now->gte($end)) {
            return false;
        }

        $workerId = (int) $plan->worker_id;
        $date = $day->toDateString();

        $clocked = WorkShift::query()
            ->where('worker_id', $workerId)
            ->where('clock_in_at', '<=', $now)
            ->where(fn ($query) => $query->whereNull('clock_out_at')->orWhere('clock_out_at', '>=', $start))
            ->exists();
        if ($clocked) {
            return false;
        }

        $absentPlanned = PlannedShift::query()
            ->where('worker_id', $workerId)
            ->whereDate('work_date', $date)
            ->where('status', PlannedShiftStatus::Published)
            ->where('kind', '!=', ShiftTypeKind::Work)
            ->exists();
        $absentApproved = AbsenceRequest::query()
            ->where('worker_id', $workerId)
            ->where('status', AbsenceRequestStatus::Approved)
            ->whereDate('date_from', '<=', $date)
            ->whereDate('date_to', '>=', $date)
            ->exists();
        if ($absentPlanned || $absentApproved) {
            return false;
        }

        $worker = Worker::query()->whereKey($workerId)->first();
        if (! $worker instanceof Worker) {
            return false;
        }

        $reference = (string) $plan->id;
        $already = $worker->notifications()
            ->where('type', WorkerNotificationType::ClockInReminder)
            ->where('reference_id', $reference)
            ->exists();
        if ($already) {
            return false;
        }

        $result = $this->send->handle(
            (int) $tenant->id,
            $workerId,
            'time.portal.push.clock_in_title',
            'time.portal.push.clock_in_body',
            ['time' => $start->format('H:i')],
            route('public.time-portal.home', ['tenant' => $tenant->id]),
            'clock_in_reminder:'.$reference,
        );

        if ($result !== SendWorkerPushAction::SENT) {
            return false;
        }

        $this->createNotification->recordOnce(
            $tenant,
            $worker,
            WorkerNotificationType::ClockInReminder,
            $reference,
        );

        return true;
    }
}
