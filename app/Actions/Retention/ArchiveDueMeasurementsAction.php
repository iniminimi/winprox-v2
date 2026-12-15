<?php

namespace App\Actions\Retention;

use App\Models\Tenant;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Dagelijks voor elke organisatie: metingen die een jaar oud zijn in een zip zetten,
 * en verlopen zips samen met hun metingen wissen.
 * Een fout bij één organisatie stopt de andere niet.
 */
final class ArchiveDueMeasurementsAction
{
    public function __construct(private ArchiveTenantMeasurementsAction $archiveTenant) {}

    /**
     * @return array{tenants: int, archived: int, removed_files: int, deleted: int, errors: int}
     */
    public function handle(bool $dryRun = false, ?CarbonInterface $now = null): array
    {
        $stats = ['tenants' => 0, 'archived' => 0, 'removed_files' => 0, 'deleted' => 0, 'errors' => 0];

        Tenant::query()
            ->orderBy('id')
            ->chunkById(50, function ($tenants) use ($dryRun, $now, &$stats): void {
                foreach ($tenants as $tenant) {
                    $stats['tenants']++;
                    try {
                        $result = $this->archiveTenant->handle($tenant, $dryRun, $now);
                        $stats['archived'] += $result['archived'];
                        $stats['removed_files'] += $result['removed_files'];
                        $stats['deleted'] += array_sum($result['deleted']);
                    } catch (Throwable $exception) {
                        $stats['errors']++;
                        report($exception);
                    }
                }
            });

        return $stats;
    }
}
