<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Data\Ops\UsbFlashSighting;
use App\Support\Ops\HardwareMac;
use App\Support\Ops\UsbClockBridge;

final class DetectUsbFlashTargetAction
{
    public function __construct(
        private UsbClockBridge $usb,
    ) {}

    public function handle(string $board): UsbFlashSighting
    {
        // Niet in tests: op Windows telt de limiet de kloktijd van de hele testrun.
        if (! app()->runningUnitTests()) {
            set_time_limit(90);
        }

        if (! in_array($board, UsbClockBridge::BOARDS, true) || ! $this->usb->available($board)) {
            return new UsbFlashSighting('unavailable');
        }

        $ports = $this->usb->clockPorts($board);
        if ($ports === []) {
            return new UsbFlashSighting('none');
        }
        if (count($ports) > 1) {
            return new UsbFlashSighting('ambiguous');
        }

        $mac = $this->usb->readMac($ports[0]);
        if ($mac === null) {
            return new UsbFlashSighting('unreadable');
        }

        return new UsbFlashSighting(
            status: 'found',
            typeLabel: UsbClockBridge::label($board),
            macDisplay: (string) HardwareMac::formatForDisplay($mac),
            mac: $mac,
        );
    }
}
