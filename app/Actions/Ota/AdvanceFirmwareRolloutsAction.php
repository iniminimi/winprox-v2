<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Enums\FirmwareRolloutMode;
use App\Enums\FirmwareRolloutStatus;
use App\Enums\HardwareDeviceType;
use App\Enums\OtaDeviceState;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use App\Support\Ota\OtaSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Fasen van een goedgekeurde uitrol (scheduler, elke minuut):
 * - Fase 1: alleen testtoestellen. Klaar als ze allemaal de nieuwe versie draaien, na de start
 *   gepingd hebben en geen fout of terugkeer meldden.
 * - Fase 2: klanten in groepjes (batch_size). Vannacht/tijdstip: één groep per venster (nacht).
 *   Onmiddellijk: eerst ~10 minuten wachten na fase 1, daarna om de paar minuten een groep.
 * Met de noodrem aan of een gestopte uitrol komt er geen nieuwe groep bij.
 * Oude uitrollen zonder mode (met de hand gekozen toestellen) blijven zoals ze zijn.
 * "Nu bijwerken" (één prikklok, mode device) is geen groepsuitrol: die heeft geen fasen.
 */
final class AdvanceFirmwareRolloutsAction
{
    public const IMMEDIATE_WAIT_MINUTES = 10;

    public const IMMEDIATE_GAP_MINUTES = 5;

    public function __construct(private LogAuditAction $audit) {}

    /** @return int aantal uitrollen dat een stap zette */
    public function handle(?CarbonInterface $now = null): int
    {
        $now = CarbonImmutable::instance($now ?? now());
        $steps = 0;

        $rollouts = FirmwareRollout::query()
            ->where('status', FirmwareRolloutStatus::Active->value)
            ->whereNotNull('mode')
            ->where('mode', '!=', FirmwareRolloutMode::Device->value)
            ->where('starts_at', '<=', $now)
            ->with('release')
            ->get();

        foreach ($rollouts as $rollout) {
            if ($rollout->release === null) {
                continue;
            }
            if ($rollout->phase === 1 && $this->testPhaseHealthy($rollout)) {
                $this->finishTestPhase($rollout, $now);
                $steps++;
            }
            if ($rollout->phase === 2 && $rollout->next_batch_at !== null && ! $rollout->next_batch_at->isAfter($now)
                && ! PlatformOtaSetting::updatesStopped()) {
                $this->releaseBatch($rollout, $now);
                $steps++;
            }
        }

        return $steps;
    }

    private function testPhaseHealthy(FirmwareRollout $rollout): bool
    {
        // Een testtoestel dat met "Nu bijwerken" dezelfde versie kreeg, telt ook mee.
        $devices = HardwareDevice::query()
            ->where(fn ($q) => $q->where('ota_rollout_id', $rollout->id)
                ->orWhereIn('ota_rollout_id', FirmwareRollout::query()->select('id')
                    ->where('firmware_release_id', $rollout->firmware_release_id)
                    ->where('mode', FirmwareRolloutMode::Device->value)))
            ->where('is_test_device', true)
            ->get(['id', 'firmware_version', 'ota_state', 'last_ping_at']);
        if ($devices->isEmpty()) {
            return false;
        }

        return $devices->every(fn (HardwareDevice $d): bool => $d->firmware_version === $rollout->release?->version
            && ! in_array($d->ota_state, [OtaDeviceState::Failed, OtaDeviceState::RolledBack], true)
            && $d->last_ping_at !== null
            && ! $d->last_ping_at->lessThan($rollout->starts_at));
    }

    private function finishTestPhase(FirmwareRollout $rollout, CarbonImmutable $now): void
    {
        $next = $rollout->mode === FirmwareRolloutMode::Immediate
            ? $now->addMinutes(self::IMMEDIATE_WAIT_MINUTES)
            : OtaSchedule::nextStart($now, $this->windowFrom($rollout));

        $rollout->forceFill([
            'phase' => 2,
            'test_phase_done_at' => $now,
            'next_batch_at' => $next,
        ])->save();

        $this->audit->handle(
            userId: null,
            tenantId: null,
            action: 'firmware.rollout_test_phase_done',
            modelType: FirmwareRollout::class,
            modelId: (int) $rollout->id,
            payload: [
                'name' => $rollout->release?->variant->label().' '.$rollout->release?->version,
                'next_batch_at' => $next->setTimezone(OtaSchedule::TZ)->format('d/m/Y H:i'),
            ],
        );
    }

    private function releaseBatch(FirmwareRollout $rollout, CarbonImmutable $now): void
    {
        $release = $rollout->release;
        $size = max(1, (int) ($rollout->batch_size ?? PlatformOtaSetting::batchSize()));

        $devices = HardwareDevice::query()
            ->where('type', HardwareDeviceType::ClockDisplay->value)
            ->where('is_test_device', false)
            ->where('ota_variant', $release->variant->value)
            ->where('ota_slot', 'like', 'ota%')
            // Niet in deze uitrol en niet midden in een "Nu bijwerken".
            ->where(fn ($q) => $q->whereNull('ota_rollout_id')->orWhere(fn ($q) => $q
                ->where('ota_rollout_id', '!=', $rollout->id)
                ->whereNotIn('ota_rollout_id', FirmwareRollout::query()->select('id')
                    ->where('mode', FirmwareRolloutMode::Device->value)
                    ->where('status', FirmwareRolloutStatus::Active->value))))
            ->where(fn ($q) => $q->whereNull('firmware_version')->orWhere('firmware_version', '!=', $release->version))
            ->orderBy('id')
            ->limit($size)
            ->get(['id', 'serial_number']);

        if ($devices->isEmpty()) {
            $rollout->forceFill(['next_batch_at' => null])->save();
            $this->audit->handle(
                userId: null,
                tenantId: null,
                action: 'firmware.rollout_all_offered',
                modelType: FirmwareRollout::class,
                modelId: (int) $rollout->id,
                payload: ['name' => $release->variant->label().' '.$release->version],
            );

            return;
        }

        HardwareDevice::query()->whereIn('id', $devices->pluck('id'))->update([
            'ota_rollout_id' => $rollout->id,
            'ota_state' => OtaDeviceState::Waiting->value,
            'ota_offered_at' => $now,
            'ota_rollback_requested_at' => null,
            'ota_rollback_from' => null,
        ]);

        $batch = $rollout->batches_released + 1;
        $next = $rollout->mode === FirmwareRolloutMode::Immediate
            ? $now->addMinutes(self::IMMEDIATE_GAP_MINUTES)
            : OtaSchedule::nextStart($now, $this->windowFrom($rollout));
        $rollout->forceFill([
            'batches_released' => $batch,
            'next_batch_at' => $next,
        ])->save();

        $this->audit->handle(
            userId: null,
            tenantId: null,
            action: 'firmware.rollout_batch_released',
            modelType: FirmwareRollout::class,
            modelId: (int) $rollout->id,
            payload: [
                'name' => $release->variant->label().' '.$release->version,
                'batch' => $batch,
                'devices' => $devices->pluck('serial_number')->values()->all(),
            ],
        );
    }

    private function windowFrom(FirmwareRollout $rollout): string
    {
        return OtaSchedule::validTime($rollout->window_from) ? (string) $rollout->window_from : OtaSchedule::nightWindow()['from'];
    }
}
