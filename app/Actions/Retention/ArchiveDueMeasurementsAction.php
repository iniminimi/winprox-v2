<?php

namespace App\Actions\Retention;

use App\Models\Tenant;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Dagelijks voor elke organisatie: metingen die een jaar oud zijn in een zip zetten,
 * en verlopen zips samen met hun metingen wissen. Daarna de mails over de zip.
 * Een fout bij één organisatie stopt de andere niet.
 */
final class ArchiveDueMeasurementsAction
{
    public function __construct(
        private ArchiveTenantMeasurementsAction $archiveTenant,
        private SendMeasurementArchiveMailsAction $sendMails,
    ) {}

    /**
     * @return array{tenants: int, archived: int, removed_files: int, deleted: int, mailed: int, errors: int}
     */
    public function handle(bool $dryRun = false, ?CarbonInterface $now = null): array
    {
        $stats = ['tenants' => 0, 'archived' => 0, 'removed_files' => 0, 'deleted' => 0, 'mailed' => 0, 'errors' => 0];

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

                    try {
                        $mails = $this->sendMails->handle($tenant, $dryRun, $now);
                        $stats['mailed'] += $mails['ready'] + $mails['warning'];
                    } catch (Throwable $exception) {
                        report($exception);
                    }
                }
            });

        return $stats;
    }
}
