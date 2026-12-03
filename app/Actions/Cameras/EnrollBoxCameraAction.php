<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\CameraEnrollmentTicket;
use App\Support\Audit\AuditRecorder;
use App\Support\Cameras\CameraPublicKey;
use App\Support\Ops\HardwareMac;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * De camera schrijft zich in met het ticket dat ze van het scherm kreeg,
 * haar publieke sleutel en een handtekening over "winprox-enroll:<ticket>".
 * Ze komt op het clock point van het scherm en krijgt één keer een wpcam_-sleutel.
 */
final class EnrollBoxCameraAction
{
    public const SIGNED_PREFIX = 'winprox-enroll:';

    public function __construct(private AuditRecorder $audit) {}

    /**
     * @return array{camera_key: string, camera_id: string}
     */
    public function handle(string $ticket, string $publicKeyBase64, string $signatureBase64, ?string $mac): array
    {
        $key = CameraPublicKey::fromBase64($publicKeyBase64);
        if ($key === null) {
            throw new InvalidArgumentException('camera_key_invalid');
        }
        $fingerprint = $key->fingerprint();

        $result = DB::transaction(function () use ($ticket, $key, $fingerprint, $signatureBase64, $mac) {
            $row = CameraEnrollmentTicket::query()
                ->withoutGlobalScopes()
                ->where('ticket_hash', hash('sha256', $ticket))
                ->lockForUpdate()
                ->first();

            if ($row === null || ! $row->isOpen()) {
                throw new InvalidArgumentException('ticket_invalid');
            }

            if (! hash_equals($row->camera_fingerprint, $fingerprint)
                || ! $key->verifies(self::SIGNED_PREFIX.$ticket, $signatureBase64)) {
                return ['refused' => 'signature_invalid', 'row' => $row];
            }

            // Plek van het scherm: een Clock Point of een Unit.
            $column = $row->clock_point_id !== null ? 'clock_point_id' : 'unit_id';
            $placeId = (int) $row->{$column};

            $elsewhere = Camera::query()
                ->withoutGlobalScopes()
                ->where('key_fingerprint', $fingerprint)
                ->where(fn ($q) => $q->whereNull($column)->orWhere($column, '!=', $placeId))
                ->exists();
            if ($elsewhere) {
                return ['refused' => 'camera_elsewhere', 'row' => $row];
            }

            $camera = Camera::query()
                ->withoutGlobalScopes()
                ->where($column, $placeId)
                ->lockForUpdate()
                ->first() ?? new Camera;

            // De technieker zette hier een camera klaar: alleen die MAC mag erin.
            $label = HardwareMac::normalize($mac);
            if ($camera->expected_mac !== null && $label !== $camera->expected_mac) {
                return ['refused' => 'camera_not_expected', 'row' => $row];
            }

            $token = Camera::issueToken();
            $camera->tenant_id = $row->tenant_id;
            $camera->{$column} = $placeId;
            $camera->public_key = $key->base64();
            $camera->key_fingerprint = $fingerprint;
            $camera->device_hint = HardwareMac::isValid($label) ? $label : $camera->device_hint;
            $camera->token_hash = $token['hash'];
            $camera->token_prefix = $token['prefix'];
            $camera->paired_at = now();
            $camera->last_seen_at = now();
            $camera->pairing_code = null;
            $camera->pairing_expires_at = null;
            $camera->expected_mac = null;
            $camera->save();

            $row->used_at = now();
            $row->save();

            $this->audit->record(
                userId: null,
                tenantId: (int) $row->tenant_id,
                action: 'camera.enrolled',
                modelType: Camera::class,
                modelId: (int) $camera->id,
                payload: [
                    $column => $placeId,
                    'camera_id' => $key->shortId(),
                ],
            );

            return [
                'camera_key' => $token['plain'],
                'camera_id' => $key->shortId(),
            ];
        });

        // Weigering buiten de transactie loggen, anders rolt de audit mee terug.
        if (isset($result['refused'])) {
            $this->refuse($result['row'], $key, $result['refused']);
            throw new InvalidArgumentException($result['refused']);
        }

        return $result;
    }

    private function refuse(CameraEnrollmentTicket $row, CameraPublicKey $key, string $reason): void
    {
        $this->audit->record(
            userId: null,
            tenantId: (int) $row->tenant_id,
            action: 'camera.enroll_refused',
            modelType: CameraEnrollmentTicket::class,
            modelId: (int) $row->id,
            payload: [
                'clock_point_id' => $row->clock_point_id,
                'unit_id' => $row->unit_id,
                'camera_id' => $key->shortId(),
                'reason' => $reason,
            ],
        );
    }
}
