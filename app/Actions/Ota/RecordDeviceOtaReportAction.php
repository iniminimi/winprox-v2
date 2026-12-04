<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Ops\RecordHardwareDeviceEventAction;
use App\Enums\FirmwareVariant;
use App\Enums\HardwareDeviceEventType;
use App\Enums\OtaDeviceState;
use App\Models\HardwareDevice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * OTA-velden uit de ping: variant, actieve plaats, vorige versie en het resultaat
 * van de laatste update (X-WinProx-Ota-Result). Robuust zoals de rest van de ping:
 * ongeldige waarden worden genegeerd, oude firmware stuurt niets.
 *
 * Een slecht beeld stopt de hele uitrol automatisch:
 * - rolled_back:<versie>:boot (crash of herstart vóór de eerste ping 200);
 * - failed:<versie>:<reden> met een reden die op het beeld wijst (sha256,
 *   signature, variant, version, image_invalid, set_boot, no_desc).
 * Netwerkfouten (http_*, stream, …) en rolled_back:<versie>:no_ping stoppen niet.
 */
final class RecordDeviceOtaReportAction
{
    /** @var list<string> */
    private const IMAGE_FAILURES = ['sha256', 'signature', 'variant', 'version', 'image_invalid', 'set_boot', 'no_desc', 'bad_sha256', 'bad_size', 'size_mismatch'];

    public function __construct(
        private StopFirmwareRolloutAction $stop,
        private RecordHardwareDeviceEventAction $events,
    ) {}

    public function handle(
        HardwareDevice $device,
        ?string $previousVersion,
        ?string $variant,
        ?string $slot,
        ?string $result,
    ): HardwareDevice {
        if (! self::columnsReady()) {
            return $device;
        }

        $variant = FirmwareVariant::tryFrom(trim((string) $variant))?->value;
        $slot = preg_match('/^(ota_[0-9]{1,2}|factory)$/', trim((string) $slot)) === 1 ? trim((string) $slot) : null;

        $changes = [];
        if ($variant !== null && $variant !== $device->ota_variant) {
            $changes['ota_variant'] = $variant;
        }
        if ($slot !== null && $slot !== $device->ota_slot) {
            $changes['ota_slot'] = $slot;
        }
        $current = $device->firmware_version;
        if ($previousVersion !== null && $current !== null && $previousVersion !== $current) {
            $changes['ota_previous_version'] = $previousVersion;
        }
        // De prikklok draait niet meer de versie waarvoor terugzetten gevraagd werd: afgehandeld.
        if ($device->ota_rollback_from !== null && $current !== null && $current !== $device->ota_rollback_from) {
            $changes['ota_rollback_requested_at'] = null;
            $changes['ota_rollback_from'] = null;
        }

        $parsed = self::parse($result);
        if ($parsed !== null && $parsed['raw'] !== $device->ota_last_result) {
            $changes['ota_last_result'] = $parsed['raw'];
            $changes['ota_last_result_at'] = now();
            $state = match ($parsed['kind']) {
                'ok' => OtaDeviceState::Updated,
                'rolled_back' => OtaDeviceState::RolledBack,
                'failed' => OtaDeviceState::Failed,
                'rollback' => OtaDeviceState::RollbackDone,
                'rollback_refused' => OtaDeviceState::RollbackRefused,
                default => null,
            };
            if ($state !== null) {
                $changes['ota_state'] = $state->value;
            }
            if (in_array($parsed['kind'], ['rollback', 'rollback_refused'], true)) {
                $changes['ota_rollback_requested_at'] = null;
                $changes['ota_rollback_from'] = null;
            }
        }

        if ($changes === []) {
            return $device;
        }
        $device->forceFill($changes)->save();

        if ($parsed !== null && isset($changes['ota_last_result'])) {
            $this->events->handle($device, HardwareDeviceEventType::OtaResult, null, payload: [
                'result' => $parsed['raw'],
                'version' => $device->firmware_version,
                'slot' => $device->ota_slot,
            ]);
            $this->maybeStopRollout($device, $parsed);
        }

        return $device;
    }

    /**
     * @param  array{raw: string, kind: string, version: string, reason: ?string}  $parsed
     */
    private function maybeStopRollout(HardwareDevice $device, array $parsed): void
    {
        $rollout = $device->otaRollout()->with('release')->first();
        if ($rollout === null || ! $rollout->isActive() || $rollout->release?->version !== $parsed['version']) {
            return;
        }

        $bad = ($parsed['kind'] === 'rolled_back' && $parsed['reason'] === 'boot')
            || ($parsed['kind'] === 'failed' && in_array((string) $parsed['reason'], self::IMAGE_FAILURES, true));
        if ($bad) {
            $this->stop->handle($rollout, null, $device->serial_number.': '.$parsed['raw']);
        }
    }

    /**
     * "ok:abc1234", "rolled_back:abc1234:boot", "failed:abc1234:signature", "rollback:abc1234:def5678".
     *
     * @return array{raw: string, kind: string, version: string, reason: ?string}|null
     */
    public static function parse(?string $result): ?array
    {
        $raw = trim((string) $result);
        if (preg_match('/^(ok|rolled_back|failed|rollback|rollback_refused):([A-Za-z0-9._-]{1,32})(?::([A-Za-z0-9._-]{1,32}))?$/', $raw, $m) !== 1) {
            return null;
        }

        return ['raw' => $raw, 'kind' => $m[1], 'version' => $m[2], 'reason' => $m[3] ?? null];
    }

    private static ?bool $columnsReady = null;

    private static function columnsReady(): bool
    {
        return self::$columnsReady ??= (bool) Cache::remember('ops.hardware_ota_columns', 600, fn (): bool => Schema::hasColumns(
            'hardware_devices',
            ['ota_variant', 'ota_slot', 'ota_last_result', 'ota_rollout_id'],
        ));
    }

    /** Voor tests: kolomcheck opnieuw laten doen. */
    public static function forgetColumnCheck(): void
    {
        self::$columnsReady = null;
        Cache::forget('ops.hardware_ota_columns');
    }
}
