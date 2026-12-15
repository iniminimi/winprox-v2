<?php

namespace App\Actions\Retention;

use App\Enums\TenantTimeArchiveKind;
use App\Models\TenantTimeArchive;
use App\Support\Measurements\MeasurementArchiveWindow;
use Carbon\CarbonInterface;

/**
 * Kaart op het beginscherm zolang een zip met metingen klaarstaat.
 * De laatste week zegt de kaart dat de zip en die metingen bijna verdwijnen.
 */
final class ListMeasurementArchiveNoticesAction
{
    /**
     * Datums als d-m-Y, klaar om te tonen.
     *
     * @return array{from: string, to: string, last_day: string, expiring: bool}|null
     */
    public function handle(int $tenantId, ?CarbonInterface $now = null): ?array
    {
        $now = MeasurementArchiveWindow::brussels($now);
        $archive = TenantTimeArchive::query()
            ->where('tenant_id', $tenantId)
            ->where('kind', TenantTimeArchiveKind::Measurements)
            ->where('available_until', '>', $now)
            ->orderBy('period_key')
            ->first();

        if (! $archive instanceof TenantTimeArchive || $archive->available_until === null) {
            return null;
        }

        $key = (string) $archive->period_key;

        return [
            'from' => MeasurementArchiveWindow::startFromKey($key)->format('d-m-Y'),
            'to' => MeasurementArchiveWindow::lastDay($key)->format('d-m-Y'),
            'last_day' => $archive->available_until->copy()->timezone(MeasurementArchiveWindow::TZ)->subDay()->format('d-m-Y'),
            'expiring' => $now->greaterThanOrEqualTo(MeasurementArchiveWindow::warnFrom($archive->available_until)),
        ];
    }
}
