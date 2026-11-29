<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\CameraEnrollmentTicket;
use App\Models\ClockPoint;
use App\Models\Unit;
use App\Support\Audit\AuditRecorder;
use App\Support\Cameras\CameraPublicKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Het gekoppelde scherm vraagt een eenmalig ticket voor de camera in zijn doos.
 * Het ticket hoort bij de plek van het scherm (Clock Point of Unit) en bij de
 * camerasleutel die het scherm via Bluetooth las. Een andere gekoppelde camera
 * wordt niet zomaar vervangen.
 */
final class IssueBoxCameraTicketAction
{
    public const TTL_MINUTES = 10;

    public function __construct(private AuditRecorder $audit) {}

    /**
     * @return array{ticket: string, expires_at: string, camera_id: string}
     */
    public function handle(ClockPoint|Unit $place, string $publicKeyBase64): array
    {
        if ($place instanceof ClockPoint && $place->display_paired_at === null) {
            throw new InvalidArgumentException('screen_unlinked');
        }

        $key = CameraPublicKey::fromBase64($publicKeyBase64);
        if ($key === null) {
            throw new InvalidArgumentException('camera_key_invalid');
        }
        $fingerprint = $key->fingerprint();
        $column = $place instanceof ClockPoint ? 'clock_point_id' : 'unit_id';

        return DB::transaction(function () use ($place, $column, $key, $fingerprint) {
            $existing = Camera::query()
                ->withoutGlobalScopes()
                ->where($column, $place->id)
                ->lockForUpdate()
                ->first();

            // Een camera met een andere sleutel blijft. Een oude camera zonder
            // sleutel (alleen MAC of koppelcode) mag overgenomen worden.
            if ($existing !== null && $existing->isLinked()
                && $existing->key_fingerprint !== null && $existing->key_fingerprint !== $fingerprint) {
                throw new InvalidArgumentException('camera_present');
            }

            CameraEnrollmentTicket::query()
                ->withoutGlobalScopes()
                ->where($column, $place->id)
                ->whereNull('used_at')
                ->delete();

            $plain = 'wptkt_'.Str::lower(Str::random(40));
            $ticket = CameraEnrollmentTicket::query()->create([
                'tenant_id' => $place->tenant_id,
                $column => $place->id,
                'ticket_hash' => hash('sha256', $plain),
                'camera_fingerprint' => $fingerprint,
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            ]);

            $this->audit->record(
                userId: null,
                tenantId: (int) $place->tenant_id,
                action: 'camera.ticket_issued',
                modelType: CameraEnrollmentTicket::class,
                modelId: (int) $ticket->id,
                payload: [
                    $column => $place->id,
                    'camera_id' => $key->shortId(),
                ],
            );

            return [
                'ticket' => $plain,
                'expires_at' => $ticket->expires_at->toIso8601String(),
                'camera_id' => $key->shortId(),
            ];
        });
    }
}
