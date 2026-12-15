<?php

namespace App\Actions\Retention;

use App\Enums\TenantTimeArchiveKind;
use App\Models\EsgMeasurement;
use App\Models\SenseReading;
use App\Models\Tenant;
use App\Models\TenantTimeArchive;
use App\Models\UnitMeasurement;
use App\Models\User;
use App\Support\Audit\AuditRecorder;
use App\Support\Measurements\MeasurementArchiveWindow;
use App\Support\Time\TimeArchiveZip;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Bewaartermijn van metingen (Sense, unitmetingen, ESG) voor één organisatie.
 *
 * Een jaar na de oudste meting gaan de eerste 6 maanden in een zip op Abonnement.
 * Die zip blijft een maand staan. Daarna worden die 6 maanden en de zip gewist.
 * Zonder zip wordt niets gewist.
 */
final class ArchiveTenantMeasurementsAction
{
    private const CHUNK = 500;

    public function __construct(private AuditRecorder $audit) {}

    /**
     * @return array{archived: int, removed_files: int, deleted: array{sense: int, unit: int, esg: int}}
     */
    public function handle(Tenant $tenant, bool $dryRun = false, ?CarbonInterface $now = null): array
    {
        $now = MeasurementArchiveWindow::brussels($now);
        $stats = ['archived' => 0, 'removed_files' => 0, 'deleted' => ['sense' => 0, 'unit' => 0, 'esg' => 0]];

        $archive = TenantTimeArchive::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('kind', TenantTimeArchiveKind::Measurements)
            ->orderBy('period_key')
            ->first();

        if ($archive instanceof TenantTimeArchive) {
            if ($archive->available_until !== null && $archive->available_until->greaterThan($now)) {
                return $stats;
            }

            $end = MeasurementArchiveWindow::blockEnd(MeasurementArchiveWindow::startFromKey((string) $archive->period_key));
            $stats['deleted'] = $this->deleteBefore($tenant, $end, $dryRun);
            $stats['removed_files']++;
            if ($dryRun) {
                return $stats;
            }
            $this->removeArchive($tenant, $archive);
            $this->audit->record(
                userId: null,
                tenantId: (int) $tenant->id,
                action: 'measurement_archive.pruned',
                modelType: TenantTimeArchive::class,
                modelId: (int) $archive->id,
                payload: [
                    'period_key' => (string) $archive->period_key,
                    'deleted' => $stats['deleted'],
                ],
            );
        }

        $oldest = $this->oldest($tenant);
        if ($oldest === null) {
            return $stats;
        }

        $start = MeasurementArchiveWindow::blockStart($oldest);
        if (! MeasurementArchiveWindow::isDue($start, $now)) {
            return $stats;
        }

        if (! $dryRun) {
            $this->archiveBlock($tenant, $start, $now);
        }
        $stats['archived']++;

        return $stats;
    }

    private function archiveBlock(Tenant $tenant, Carbon $start, Carbon $now): void
    {
        $end = MeasurementArchiveWindow::blockEnd($start);
        $key = MeasurementArchiveWindow::key($start);
        $path = TenantTimeArchive::DIRECTORY.'/'.$tenant->id.'/metingen-'.$key.'.zip';
        $locale = $this->locale($tenant);

        $files = [];
        try {
            $files = [
                'sense.csv' => $this->senseCsv($tenant, $end, $locale),
                'unitmetingen.csv' => $this->unitCsv($tenant, $end, $locale),
                'esg.csv' => $this->esgCsv($tenant, $end, $locale),
            ];

            TimeArchiveZip::addFiles($path, $files);

            foreach ($files as $name => $file) {
                if (TimeArchiveZip::uncompressedSize($path, $name) !== filesize($file)) {
                    throw new RuntimeException('archive_incomplete');
                }
            }
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
        }

        $row = TenantTimeArchive::query()->withoutGlobalScopes()->firstOrNew([
            'tenant_id' => $tenant->id,
            'kind' => TenantTimeArchiveKind::Measurements,
            'period_key' => $key,
        ]);
        $row->path = $path;
        $row->bytes = (int) Storage::disk(TenantTimeArchive::DISK)->size($path);
        if (! $row->exists) {
            $row->available_until = MeasurementArchiveWindow::availableUntil($start, $now);
        }
        $row->save();

        $this->audit->record(
            userId: null,
            tenantId: (int) $tenant->id,
            action: 'measurement_archive.created',
            modelType: TenantTimeArchive::class,
            modelId: (int) $row->id,
            payload: [
                'period_key' => $key,
                'bytes' => (int) $row->bytes,
                'available_until' => $row->available_until?->toIso8601String(),
            ],
        );
    }

    private function removeArchive(Tenant $tenant, TenantTimeArchive $archive): void
    {
        $path = (string) $archive->path;
        if ($path !== '' && str_starts_with($path, TenantTimeArchive::DIRECTORY.'/'.$tenant->id.'/') && ! str_contains($path, '..')) {
            Storage::disk(TenantTimeArchive::DISK)->delete($path);
        }
        $archive->delete();
    }

    /**
     * @return array{sense: int, unit: int, esg: int}
     */
    private function deleteBefore(Tenant $tenant, Carbon $end, bool $dryRun): array
    {
        return [
            'sense' => $this->deleteRows(SenseReading::class, $tenant, $end, $dryRun),
            'unit' => $this->deleteRows(UnitMeasurement::class, $tenant, $end, $dryRun),
            'esg' => $this->deleteRows(EsgMeasurement::class, $tenant, $end, $dryRun),
        ];
    }

    /**
     * @param  class-string<SenseReading|UnitMeasurement|EsgMeasurement>  $model
     */
    private function deleteRows(string $model, Tenant $tenant, Carbon $end, bool $dryRun): int
    {
        $query = fn (): Builder => $model::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('recorded_at', '<', $end);

        if ($dryRun) {
            return $query()->count();
        }

        $deleted = 0;
        while (true) {
            $ids = $query()->orderBy('id')->limit(self::CHUNK)->pluck('id')->all();
            if ($ids === []) {
                break;
            }
            $deleted += $model::query()->withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->whereIn('id', $ids)
                ->delete();
        }

        return $deleted;
    }

    private function oldest(Tenant $tenant): ?Carbon
    {
        $oldest = null;
        foreach ([SenseReading::class, UnitMeasurement::class, EsgMeasurement::class] as $model) {
            $value = $model::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->min('recorded_at');
            if ($value === null || $value === '') {
                continue;
            }
            $at = Carbon::parse((string) $value, (string) config('app.timezone'));
            if ($oldest === null || $at->lessThan($oldest)) {
                $oldest = $at;
            }
        }

        return $oldest;
    }

    private function senseCsv(Tenant $tenant, Carbon $end, string $locale): string
    {
        $handle = $this->open($this->header($locale, 'sense', [
            'location', 'unit', 'recorded_at', 'temperature', 'humidity', 'co2', 'voc',
        ]), $file);

        SenseReading::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('recorded_at', '<', $end)
            ->with(['point.unit.location'])
            ->orderBy('id')
            ->chunkById(self::CHUNK, function ($readings) use ($handle): void {
                foreach ($readings as $reading) {
                    $unit = $reading->point?->unit;
                    fputcsv($handle, [
                        (string) $reading->id,
                        $this->cell($unit?->location?->name),
                        $this->cell($unit?->name),
                        $this->local($reading->recorded_at),
                        $this->number($reading->temperature),
                        $this->number($reading->humidity),
                        (string) $reading->co2,
                        (string) $reading->voc,
                    ], ';');
                }
            });

        fclose($handle);

        return $file;
    }

    private function unitCsv(Tenant $tenant, Carbon $end, string $locale): string
    {
        $handle = $this->open($this->header($locale, 'unit', [
            'location', 'unit', 'field', 'value', 'unit_of_measure', 'source', 'worker', 'user', 'recorded_at',
        ]), $file);

        UnitMeasurement::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('recorded_at', '<', $end)
            ->with(['unit', 'location', 'field', 'worker', 'user'])
            ->orderBy('id')
            ->chunkById(self::CHUNK, function ($measurements) use ($handle, $locale): void {
                foreach ($measurements as $measurement) {
                    fputcsv($handle, [
                        (string) $measurement->id,
                        $this->cell($measurement->location?->name),
                        $this->cell($measurement->unit?->name),
                        $this->cell($measurement->field?->name),
                        $this->value($measurement->value_numeric, $measurement->value_boolean, $measurement->value_string, null, $locale),
                        $this->cell($measurement->field?->unit_of_measure),
                        $this->cell($measurement->source?->value),
                        $this->cell($measurement->worker?->displayName()),
                        $this->cell($measurement->user?->name),
                        $this->local($measurement->recorded_at),
                    ], ';');
                }
            });

        fclose($handle);

        return $file;
    }

    private function esgCsv(Tenant $tenant, Carbon $end, string $locale): string
    {
        $handle = $this->open($this->header($locale, 'esg', [
            'location', 'unit', 'indicator', 'value', 'unit_of_measure', 'worker', 'corrects', 'recorded_at',
        ]), $file);

        EsgMeasurement::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('recorded_at', '<', $end)
            ->with(['unit', 'location', 'indicator', 'worker'])
            ->orderBy('id')
            ->chunkById(self::CHUNK, function ($measurements) use ($handle, $locale): void {
                foreach ($measurements as $measurement) {
                    fputcsv($handle, [
                        (string) $measurement->id,
                        $this->cell($measurement->location?->name),
                        $this->cell($measurement->unit?->name),
                        $this->cell($measurement->indicator?->name),
                        $this->value($measurement->value_numeric, $measurement->value_boolean, $measurement->value_string, $measurement->value_json, $locale),
                        $this->cell($measurement->indicator?->unit_of_measure),
                        $this->cell($measurement->worker?->displayName()),
                        $measurement->corrects_measurement_id === null ? '' : (string) $measurement->corrects_measurement_id,
                        $this->local($measurement->recorded_at),
                    ], ';');
                }
            });

        fclose($handle);

        return $file;
    }

    /**
     * Tijdelijk CSV-bestand met BOM en kop, zoals de andere exports.
     *
     * @param  list<string>  $header
     * @return resource
     */
    private function open(array $header, ?string &$file)
    {
        $file = tempnam(sys_get_temp_dir(), 'wp-metingen-');
        $handle = $file === false ? false : fopen($file, 'wb');
        if ($file === false || $handle === false) {
            throw new RuntimeException('archive_unreadable');
        }
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, $header, ';');

        return $handle;
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function header(string $locale, string $group, array $keys): array
    {
        $header = ['id'];
        foreach ($keys as $key) {
            $header[] = (string) __('subscription.measurement_archives.columns.'.$group.'.'.$key, [], $locale);
        }

        return $header;
    }

    private function value(mixed $numeric, ?bool $boolean, ?string $string, mixed $json, string $locale): string
    {
        if ($numeric !== null && $numeric !== '') {
            return $this->number($numeric);
        }
        if ($boolean !== null) {
            return (string) __($boolean ? 'unit_measurements.value.yes' : 'unit_measurements.value.no', [], $locale);
        }
        if ($string !== null && $string !== '') {
            return $this->cell($string);
        }
        if ($json !== null) {
            return $this->cell((string) json_encode($json, JSON_UNESCAPED_UNICODE));
        }

        return '';
    }

    private function number(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.');
    }

    private function local(mixed $value): string
    {
        if (! $value instanceof CarbonInterface) {
            return '';
        }

        return $value->copy()->timezone(MeasurementArchiveWindow::TZ)->format('Y-m-d H:i');
    }

    private function locale(Tenant $tenant): string
    {
        $locale = User::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->orderBy('id')
            ->value('locale');

        return is_string($locale) && $locale !== '' ? $locale : (string) config('app.locale', 'nl');
    }

    private function cell(mixed $value): string
    {
        $text = $value === null ? '' : (string) $value;
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@'], true)) {
            return "'".$text;
        }

        return $text;
    }
}
