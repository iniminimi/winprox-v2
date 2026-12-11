<?php

namespace App\Actions\Time;

use App\Events\Time\PlannedShiftPayrollCodesSet;
use App\Exceptions\RosterValidationException;
use App\Models\PayrollCode;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\Worker;
use App\Support\Time\RosterBlockNormalizer;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Support\Facades\DB;

/**
 * Geeft één of meer roosterdagen een looncode, ook in het verleden (een
 * ziektebriefje dat achteraf binnenkomt). Alleen de code wijzigt: geen
 * status, geen melding aan de uitvoerder (die ziet geen codes).
 */
class SetPlannedShiftPayrollCodeAction
{
    /**
     * @param  list<array{planned_shift_id: int, payroll_code_id: ?int}>  $assignments
     * @param  list<int>|null  $actorLocationIds  null = alle locaties
     * @return int aantal gewijzigde dagen
     */
    public function handle(Tenant $tenant, array $assignments, ?int $actorUserId, ?array $actorLocationIds = null): int
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $wanted = [];
        foreach ($assignments as $assignment) {
            $id = (int) ($assignment['planned_shift_id'] ?? 0);
            if ($id > 0) {
                $value = $assignment['payroll_code_id'] ?? null;
                $wanted[$id] = $value !== null && $value !== '' ? (int) $value : null;
            }
        }
        if ($wanted === []) {
            return 0;
        }

        $payrollCodes = PayrollCode::query()->where('tenant_id', $tenant->id)->get()->keyBy('id');

        $changes = DB::transaction(function () use ($tenant, $wanted, $payrollCodes, $actorLocationIds) {
            $shifts = PlannedShift::query()
                ->where('tenant_id', $tenant->id)
                ->whereIn('id', array_keys($wanted))
                ->whereIn('worker_id', Worker::query()
                    ->select('workers.id')
                    ->where('workers.tenant_id', $tenant->id)
                    ->visibleForLocations($actorLocationIds))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($shifts->count() !== count($wanted)) {
                throw new RosterValidationException('time.schedule.errors.unknown_block');
            }

            $changes = [];
            foreach ($wanted as $id => $codeId) {
                /** @var PlannedShift $shift */
                $shift = $shifts->get($id);
                $previous = $shift->payroll_code_id !== null ? (int) $shift->payroll_code_id : null;
                $codeId = RosterBlockNormalizer::payrollCodeId(
                    $codeId,
                    $shift->kind,
                    $payrollCodes,
                    $previous !== null ? [$previous] : [],
                );
                if ($codeId === $previous) {
                    continue;
                }

                $shift->payroll_code_id = $codeId;
                $shift->save();
                $changes[] = [
                    'planned_shift_id' => (int) $shift->id,
                    'worker_id' => (int) $shift->worker_id,
                    'work_date' => $shift->work_date->toDateString(),
                    'payroll_code_id' => $codeId,
                    'previous_payroll_code_id' => $previous,
                ];
            }

            return $changes;
        });

        if ($changes !== []) {
            event(new PlannedShiftPayrollCodesSet((int) $tenant->id, $actorUserId, $changes));
        }

        return count($changes);
    }
}
