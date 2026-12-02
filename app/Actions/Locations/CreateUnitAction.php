<?php

namespace App\Actions\Locations;

use App\Actions\Communication\EnsureUnitTranslationSlotsAction;
use App\Actions\UnitMeasurements\SyncUnitMeasureFieldsAction;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Support\Audit\AuditRecorder;
use App\Support\Tenant\TenantWorkMenuAccess;
use App\Support\Translation\LocaleSupport;
use Illuminate\Support\Facades\Schema;

class CreateUnitAction
{
    public function __construct(
        private AuditRecorder $audit,
        private EnsureUnitTranslationSlotsAction $ensureTranslationSlots,
        private SyncUnitMeasureFieldsAction $syncMeasureFields,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Location $location, array $data, int $tenantId, ?int $actorUserId = null, bool $translate = true): Unit
    {
        $tenant = Tenant::query()->findOrFail($tenantId);
        $tenant->assertCanAddUnits(1);

        $payload = [
            'tenant_id' => $tenantId,
            'location_id' => $location->id,
            'name' => trim((string) $data['name']),
            'description' => $data['description'] ?? null,
            'original_language' => LocaleSupport::normalize($data['original_language'] ?? null),
            'is_active' => true,
            'public_reports_enabled' => TenantWorkMenuAccess::effectivePublicReportsFlag(
                $tenant,
                array_key_exists('public_reports_enabled', $data) ? (bool) $data['public_reports_enabled'] : true,
                false,
            ),
            'allow_reservations' => array_key_exists('allow_reservations', $data)
                ? (bool) $data['allow_reservations']
                : false,
            'allow_unit_checks' => array_key_exists('allow_unit_checks', $data)
                ? (bool) $data['allow_unit_checks']
                : false,
            'allow_unit_measurements' => array_key_exists('allow_unit_measurements', $data)
                ? (bool) $data['allow_unit_measurements']
                : false,
            'require_reporter_contact' => array_key_exists('require_reporter_contact', $data)
                ? (bool) $data['require_reporter_contact']
                : false,
            'require_reporter_email_verification' => array_key_exists('require_reporter_email_verification', $data)
                ? (bool) $data['require_reporter_email_verification']
                : false,
        ];

        if (Schema::hasColumn('units', 'category_id')) {
            $payload['category_id'] = $data['category_id'] ?? null;
        }

        if (Schema::hasColumn('units', 'unit_check_list_id')) {
            $payload['unit_check_list_id'] = $data['unit_check_list_id'] ?? null;
        }

        if (Schema::hasColumn('units', 'external_id') && array_key_exists('external_id', $data)) {
            $externalId = trim((string) ($data['external_id'] ?? ''));
            $payload['external_id'] = $externalId !== '' ? $externalId : null;
        }

        if (Schema::hasColumn('units', 'import_batch_id') && array_key_exists('import_batch_id', $data)) {
            $payload['import_batch_id'] = $data['import_batch_id'];
        }

        if (Schema::hasColumn('units', 'roster_code') && array_key_exists('roster_code', $data)) {
            $code = Unit::normalizeRosterCode((string) ($data['roster_code'] ?? ''));
            $payload['roster_code'] = $code !== '' ? $code : null;
        }

        if (Schema::hasColumn('units', 'is_site_unit')) {
            $payload['is_site_unit'] = array_key_exists('is_site_unit', $data)
                ? (bool) $data['is_site_unit']
                : false;
        }

        if (Schema::hasColumn('units', 'latitude') && array_key_exists('latitude', $data)) {
            $payload['latitude'] = self::nullableCoord($data['latitude'] ?? null, -90, 90);
        }

        if (Schema::hasColumn('units', 'longitude') && array_key_exists('longitude', $data)) {
            $payload['longitude'] = self::nullableCoord($data['longitude'] ?? null, -180, 180);
        }

        $unit = Unit::create($payload);

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'unit.created',
            modelType: Unit::class,
            modelId: (int) $unit->id,
            payload: ['id' => $unit->id, 'name' => $unit->name, 'location_id' => $unit->location_id],
        );

        $unit = $unit->fresh();
        if ($translate) {
            $this->ensureTranslationSlots->handle($unit);
        }

        if (array_key_exists('measure_field_ids', $data)) {
            $ids = is_array($data['measure_field_ids'])
                ? array_map('intval', $data['measure_field_ids'])
                : [];
            $this->syncMeasureFields->handle($unit, $ids, $actorUserId);
            $unit = $unit->fresh();
        }

        return $unit;
    }

    private static function nullableCoord(mixed $value, float $min, float $max): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (! is_numeric($value)) {
            return null;
        }

        $n = (float) $value;
        if ($n < $min || $n > $max) {
            return null;
        }

        return $n;
    }
}
