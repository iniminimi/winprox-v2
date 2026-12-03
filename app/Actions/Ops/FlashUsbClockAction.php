<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Data\Ops\UsbFlashSighting;
use App\Support\Ops\UsbClockBridge;

final class FlashUsbClockAction
{
    public function __construct(
        private UsbClockBridge $usb,
        private DetectUsbFlashTargetAction $detect,
        private RecordHardwareDeviceFlashAction $record,
    ) {}

    public function handle(string $expectedMac, string $board, ?int $actorUserId): UsbFlashSighting
    {
        // Niet in tests: op Windows telt de limiet de kloktijd van de hele testrun.
        if (! app()->runningUnitTests()) {
            set_time_limit(320);
        }

        $seen = $this->detect->handle($board);
        if ($seen->status !== 'found') {
            return $seen;
        }
        if ($seen->mac !== strtoupper($expectedMac)) {
            return new UsbFlashSighting('changed', $seen->typeLabel, $seen->macDisplay, $seen->mac);
        }

        $ports = $this->usb->clockPorts($board);
        if (count($ports) !== 1) {
            return new UsbFlashSighting('changed', $seen->typeLabel, $seen->macDisplay, $seen->mac);
        }

        $ok = $this->usb->flash($ports[0], $board);
        $this->record->handle($seen->mac, $board, $ok, $actorUserId);

        return new UsbFlashSighting(
            status: $ok ? 'ok' : 'failed',
            typeLabel: $seen->typeLabel,
            macDisplay: $seen->macDisplay,
            mac: $seen->mac,
        );
    }
}
