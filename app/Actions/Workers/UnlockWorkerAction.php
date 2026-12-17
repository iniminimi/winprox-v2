<?php

declare(strict_types=1);

namespace App\Actions\Workers;

use App\Models\Worker;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Ontgrendelen: heft de blokkade na foute aanmeldpogingen op én wist de
 * aanmeldmethode, want wie twee keer mist is die meestal vergeten.
 * - Pincodemodus: de pincode verdwijnt; de uitvoerder kiest een nieuwe. De gsm blijft gekoppeld.
 * - Icoonmodus: het icoon verdwijnt; de uitvoerder meldt zich met de naam aan en kiest een nieuw
 *   icoon. De toestelkoppeling gaat mee weg (anders vraagt het onthouden toestel nog het oude
 *   icoon) en wordt bij die aanmelding opnieuw gelegd. Een klokscherm-pincode blijft.
 * Passkeys blijven altijd staan. Voor een nieuwe gsm: ReleaseWorkerPhoneAction.
 */
class UnlockWorkerAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Worker $worker, int $tenantId, ?int $actorUserId = null, ?int $actorWorkerId = null): Worker
    {
        if ((int) $worker->tenant_id !== $tenantId) {
            throw new InvalidArgumentException('tenant_mismatch');
        }

        $pinMode = (bool) $worker->tenant?->requiresWorkerPin();

        $fresh = DB::transaction(function () use ($worker, $pinMode): Worker {
            $changes = [
                'field_icon_failed_attempts' => 0,
                'field_icon_locked_at' => null,
            ];

            if ($pinMode) {
                $changes['clock_pin_hash'] = null;
            } else {
                $changes['field_icon_slug'] = null;
                $changes['clock_device_id'] = null;
                $worker->forceFill(['clock_device_id' => null])->save();
                $worker->devices()->delete();
            }

            $worker->forceFill($changes)->save();

            return $worker->fresh();
        });

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->tenant_id,
            action: 'worker.unlocked',
            modelType: Worker::class,
            modelId: (int) $fresh->id,
            payload: array_filter([
                'worker_id' => (int) $fresh->id,
                'reset' => $pinMode ? 'pin' : 'icon',
                'by_worker_id' => $actorWorkerId,
            ], fn ($value) => $value !== null),
        );

        return $fresh;
    }
}
