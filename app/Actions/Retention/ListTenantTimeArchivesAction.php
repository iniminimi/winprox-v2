<?php

namespace App\Actions\Retention;

use App\Data\Retention\TimeArchiveListItem;
use App\Enums\TenantTimeArchiveKind;
use App\Models\Tenant;
use App\Models\TenantTimeArchive;
use App\Support\Measurements\MeasurementArchiveWindow;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Zichtbare zipbestanden op Abonnement. Alleen wat nog binnen de termijn valt. */
final class ListTenantTimeArchivesAction
{
    /**
     * @return Collection<int, TimeArchiveListItem>
     */
    public function handle(Tenant $tenant, ?CarbonInterface $now = null): Collection
    {
        $rows = TenantTimeArchive::query()
            ->where('tenant_id', $tenant->id)
            ->where('available_until', '>', $now ?? now())
            ->get();

        return collect([TenantTimeArchiveKind::Year, TenantTimeArchiveKind::Measurements, TenantTimeArchiveKind::Photos])
            ->flatMap(fn (TenantTimeArchiveKind $kind): Collection => $rows
                ->filter(fn (TenantTimeArchive $row): bool => $row->kind === $kind)
                ->sortByDesc('period_key')
                ->values())
            ->map(fn (TenantTimeArchive $row): TimeArchiveListItem => new TimeArchiveListItem(
                archive: $row,
                label: $this->label($row),
                lastDay: $row->available_until->copy()->timezone(MeasurementArchiveWindow::TZ)->subDay()->format('d-m-Y'),
            ))
            ->values();
    }

    private function label(TenantTimeArchive $archive): string
    {
        $key = (string) $archive->period_key;

        return (string) match ($archive->kind) {
            TenantTimeArchiveKind::Year => __('subscription.time_archives.year', ['year' => $key]),
            TenantTimeArchiveKind::Measurements => __('subscription.measurement_archives.label', [
                'from' => MeasurementArchiveWindow::startFromKey($key)->format('d-m-Y'),
                'to' => MeasurementArchiveWindow::lastDay($key)->format('d-m-Y'),
            ]),
            TenantTimeArchiveKind::Photos => __('subscription.time_archives.photos', ['period' => $key]),
        };
    }
}
