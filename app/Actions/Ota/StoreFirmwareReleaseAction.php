<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Data\Ota\StoreFirmwareReleaseData;
use App\Enums\FirmwareReleaseStatus;
use App\Models\FirmwareRelease;
use App\Support\Ota\FirmwareImage;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Bewaart een ondertekende release. Eerst alles controleren, pas dan opslaan:
 * grootte, sha256, handtekening (publieke sleutel uit config/ota.php),
 * project_name winprox-<variant> en versie in esp_app_desc, geen "-dirty",
 * en het bewijs van de toesteltest (bewijs_sig, gebonden aan variant, versie en sha256).
 */
final class StoreFirmwareReleaseAction
{
    public function __construct(
        private LogAuditAction $audit,
        private NotifySuperusersOfFirmwareAction $notify,
    ) {}

    public function handle(StoreFirmwareReleaseData $data, string $firmwareBytes, int $actorUserId): FirmwareRelease
    {
        if ($data->testEvidence === '') {
            throw new InvalidArgumentException('ota_evidence_missing');
        }
        if (str_ends_with($data->version, '-dirty') || $data->version === 'onbekend') {
            throw new InvalidArgumentException('ota_version_dirty');
        }
        if (strlen($firmwareBytes) !== $data->size || $data->size > (int) config('ota.max_size')) {
            throw new InvalidArgumentException('ota_size_mismatch');
        }
        if (! hash_equals($data->sha256, hash('sha256', $firmwareBytes))) {
            throw new InvalidArgumentException('ota_sha256_mismatch');
        }
        if (! FirmwareImage::signatureValid($firmwareBytes, $data->signature, (string) config('ota.public_key'))) {
            throw new InvalidArgumentException('ota_signature_invalid');
        }
        $evidence = FirmwareImage::evidenceMessage($data->variant->value, $data->version, $data->sha256, $data->testEvidence);
        if (! FirmwareImage::signatureValid($evidence, $data->evidenceSignature, (string) config('ota.public_key'))) {
            throw new InvalidArgumentException('ota_evidence_invalid');
        }
        // "Wat is er veranderd": verplicht en mee ondertekend (oude pakketten hebben het niet).
        if (trim($data->changes) === '' || $data->changesSignature === '') {
            throw new InvalidArgumentException('ota_changes_missing');
        }
        $changes = FirmwareImage::changesMessage($data->variant->value, $data->version, $data->sha256, $data->changes);
        if (! FirmwareImage::signatureValid($changes, $data->changesSignature, (string) config('ota.public_key'))) {
            throw new InvalidArgumentException('ota_changes_invalid');
        }
        $desc = FirmwareImage::describe($firmwareBytes);
        if ($desc === null) {
            throw new InvalidArgumentException('ota_image_invalid');
        }
        if ($desc['project'] !== $data->variant->projectName()) {
            throw new InvalidArgumentException('ota_variant_mismatch');
        }
        if ($desc['version'] !== $data->version) {
            throw new InvalidArgumentException('ota_version_mismatch');
        }
        if (FirmwareRelease::query()->where('variant', $data->variant->value)->where('version', $data->version)->exists()) {
            throw new InvalidArgumentException('ota_release_exists');
        }

        $path = 'firmware/'.$data->variant->value.'/'.$data->version.'.bin';
        Storage::disk((string) config('ota.disk'))->put($path, $firmwareBytes);

        $release = FirmwareRelease::query()->create([
            'variant' => $data->variant->value,
            'version' => $data->version,
            'size' => $data->size,
            'sha256' => $data->sha256,
            'signature' => $data->signature,
            'path' => $path,
            'test_evidence' => $data->testEvidence,
            'description' => trim($data->changes),
            'status' => FirmwareReleaseStatus::Pending->value,
            'created_by' => $actorUserId,
        ]);

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'firmware.release_uploaded',
            modelType: FirmwareRelease::class,
            modelId: (int) $release->id,
            payload: [
                'name' => $data->variant->label().' '.$data->version,
                'variant' => $data->variant->value,
                'version' => $data->version,
                'size' => $data->size,
                'sha256' => $data->sha256,
                'status' => FirmwareReleaseStatus::Pending->value,
            ],
        );

        // Melding + e-mail aan alle superusers: er staat een nieuw flashbestand klaar.
        $this->notify->releaseWaiting($release);

        return $release;
    }
}
