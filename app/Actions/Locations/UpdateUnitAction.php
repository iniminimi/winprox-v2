<?php

namespace App\Actions\Locations;

use App\Actions\Communication\EnsureUnitTranslationSlotsAction;
use App\Actions\Communication\InvalidateUnitTranslationsOnSourceChangeAction;
use App\Actions\Issues\RemoveUnitsFromInspectionRoundsAction;
use App\Actions\QrCodes\StoreQrLinkPhotosAction;
use App\Actions\UnitMeasurements\SyncUnitMeasureFieldsAction;
use App\Enums\QrCodeStatus;
use App\Models\Unit;
use App\Support\Audit\AuditRecorder;
use App\Support\Tenant\TenantWorkMenuAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;

class UpdateUnitAction
{
    public function __construct(
        private AuditRecorder $audit,
        private StoreQrLinkPhotosAction $storeQrLinkPhotos,
        private InvalidateUnitTranslationsOnSourceChangeAction $invalidateTranslations,
        private EnsureUnitTranslationSlotsAction $ensureTranslationSlots,
        private RemoveUnitsFromInspectionRoundsAction $removeFromRounds,
        private SyncUnitMeasureFieldsAction $syncMeasureFields,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $photos
     */
    public function handle(Unit $unit, array $data, ?int $actorUserId = null, array $photos = [], bool $translate = true): Unit
    {
        $previousName = (string) $unit->name;
        $previousDescription = $unit->description;
        $unitChecksWereAllowed = $unit->allowsUnitChecks();

        $payload = [
            'name' => trim((string) $data['name']),
            'description' => $data['description'] ?? null,
        ];

        if (Schema::hasColumn('units', 'roster_code') && array_key_exists('roster_code', $data)) {
            $code = Unit::normalizeRosterCode((string) ($data['roster_code'] ?? ''));
            $payload['roster_code'] = $code !== '' ? $code : null;
        }

        if (Schema::hasColumn('units', 'latitude') && array_key_exists('latitude', $data)) {
            $payload['latitude'] = self::nullableCoord($data['latitude'] ?? null, -90, 90);
        }

        if (Schema::hasColumn('units', 'longitude') && array_key_exists('longitude', $data)) {
            $payload['longitude'] = self::nullableCoord($data['longitude'] ?? null, -180, 180);
        }

        if (array_key_exists('public_reports_enabled', $data)) {
            $unit->loadMissing('tenant');
            $payload['public_reports_enabled'] = TenantWorkMenuAccess::effectivePublicReportsFlag(
                $unit->tenant,
                (bool) $data['public_reports_enabled'],
                (bool) $unit->public_reports_enabled,
            );
        }

        if (array_key_exists('allow_reservations', $data)) {
            $payload['allow_reservations'] = (bool) $data['allow_reservations'];
        }

        if (array_key_exists('allow_unit_checks', $data)) {
            $payload['allow_unit_checks'] = (bool) $data['allow_unit_checks'];
        }

        if (array_key_exists('allow_unit_measurements', $data)) {
            $payload['allow_unit_measurements'] = (bool) $data['allow_unit_measurements'];
        }

        if (array_key_exists('require_reporter_contact', $data)) {
            $payload['require_reporter_contact'] = (bool) $data['require_reporter_contact'];
        }

        if (array_key_exists('require_reporter_email_verification', $data)) {
            $payload['require_reporter_email_verification'] = (bool) $data['require_reporter_email_verification'];
        }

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

        $unit->update($payload);

        $fresh = $unit->fresh(['category']);

        if ($unitChecksWereAllowed && ! $fresh->allowsUnitChecks()) {
            $this->removeFromRounds->handle([(int) $fresh->id], (int) $fresh->tenant_id);
        }

        if (array_key_exists('measure_field_ids', $data)) {
            $ids = is_array($data['measure_field_ids'])
                ? array_map('intval', $data['measure_field_ids'])
                : [];
            $this->syncMeasureFields->handle($fresh, $ids, $actorUserId);
            $fresh = $fresh->fresh(['category']);
        }

        if ($translate) {
            $this->invalidateTranslations->handle($fresh, $previousName, $previousDescription, $actorUserId);
            $this->ensureTranslationSlots->handle($fresh);
        }

        $storedPhotoCount = 0;
        if (! empty($photos)) {
            $activeQr = $fresh->qrCodes()
                ->where('status', QrCodeStatus::Active)
                ->orderBy('id')
                ->first();

            $storedPhotoCount = $this->storeQrLinkPhotos->handle(
                unit: $fresh,
                qrCode: $activeQr,
                photos: $photos,
                actorUserId: $actorUserId,
            );
        }

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->tenant_id,
            action: 'unit.updated',
            modelType: Unit::class,
            modelId: (int) $fresh->id,
            payload: [
                'id' => $fresh->id,
                'name' => $fresh->name,
                'photo_count' => $storedPhotoCount,
            ],
        );

        return $fresh;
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
