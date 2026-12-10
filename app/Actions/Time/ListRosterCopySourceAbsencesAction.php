<?php

namespace App\Actions\Time;

use App\Enums\ShiftTypeKind;
use App\Models\PlannedShift;
use App\Support\Time\TimeModuleAccess;
use Carbon\Carbon;

/**
 * Afwezigheid in de bronweken van "Herhaal week". Kopiëren neemt alleen
 * werkshifts mee: een afwezige dag in de bron blijft in elke herhaling
 * leeg. Dit toont de beheerder vooraf welke dagen dat zijn.
 */
class ListRosterCopySourceAbsencesAction
{
    public const LIMIT = 5;

    /**
     * @param  list<int>  $workerIds
     * @return array{total: int, items: list<array{name: string, date: string, code: string}>}
     */
    public function handle(int $tenantId, string $sourceWeekStart, int $cycleWeeks, array $workerIds): array
    {
        TimeModuleAccess::assertEnabledForTenantId($tenantId);

        $workerIds = array_values(array_unique(array_map('intval', $workerIds)));
        if ($workerIds === []) {
            return ['total' => 0, 'items' => []];
        }

        $cycleWeeks = max(1, min(CopyRosterWeeksAction::MAX_CYCLE_WEEKS, $cycleWeeks));
        $timezone = (string) config('app.timezone');
        $monday = Carbon::parse($sourceWeekStart, $timezone)->startOfWeek(Carbon::MONDAY);
        $end = $monday->copy()->addWeeks($cycleWeeks)->subDay();

        $rows = PlannedShift::query()
            ->with(['worker', 'shiftType'])
            ->where('tenant_id', $tenantId)
            ->whereIn('worker_id', $workerIds)
            ->where('kind', '!=', ShiftTypeKind::Work->value)
            ->whereBetween('work_date', [$monday->toDateString(), $end->toDateString()])
            ->orderBy('work_date')
            ->get();

        // Eén regel per uitvoerder per dag, ook bij een gedeeltelijke afwezigheid in twee blokken.
        $unique = $rows->unique(fn (PlannedShift $shift) => $shift->worker_id.'|'.$shift->work_date->toDateString())->values();

        $items = $unique
            ->take(self::LIMIT)
            ->map(fn (PlannedShift $shift) => [
                'name' => (string) ($shift->worker?->displayName() ?? ''),
                'date' => $shift->work_date->toDateString(),
                'code' => (string) ($shift->shiftType?->code ?? strtoupper($shift->kind->value)),
            ])
            ->all();

        return ['total' => $unique->count(), 'items' => $items];
    }
}
