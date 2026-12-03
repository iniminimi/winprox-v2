<?php

declare(strict_types=1);

namespace App\Actions\Screens;

use App\Actions\Time\UnlinkClockPointDisplayAction;
use App\Models\ClockPoint;
use App\Models\Screen;
use App\Support\Ops\HardwareMac;

/**
 * Eén toestel hangt op één plek. Wordt een scherm gekoppeld aan een Clock
 * Point of een lokaal, dan vervallen zijn oudere koppelingen elders in de
 * organisatie. Anders blijft de oude plek "gekoppeld" tonen en bewaart ze
 * instellingen die het toestel nooit ophaalt.
 */
class ReleaseOtherDisplayLinksAction
{
    private const MAC_SQL = "REPLACE(REPLACE(UPPER(%s), ':', ''), '-', '') = ?";

    public function __construct(
        private UnlinkClockPointDisplayAction $unlinkClock,
        private UnlinkScreenAction $unlinkScreen,
    ) {}

    /** @return int aantal vrijgegeven koppelingen */
    public function handle(
        ?string $deviceHint,
        int $tenantId,
        ?int $actorUserId,
        ?ClockPoint $keepClockPoint = null,
        ?Screen $keepScreen = null,
    ): int {
        $mac = HardwareMac::normalize($deviceHint);
        if (! HardwareMac::isValid($mac)) {
            return 0;
        }

        $released = 0;

        $points = ClockPoint::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('display_device_hint')
            ->whereNotNull('display_secret')
            ->whereRaw(sprintf(self::MAC_SQL, 'display_device_hint'), [$mac])
            ->when($keepClockPoint, fn ($q) => $q->whereKeyNot($keepClockPoint->id))
            ->get();

        foreach ($points as $point) {
            $this->unlinkClock->handle($point, $tenantId, $actorUserId);
            $released++;
        }

        $screens = Screen::query()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('unit_id')
            ->whereNotNull('paired_at')
            ->whereNotNull('device_hint')
            ->whereRaw(sprintf(self::MAC_SQL, 'device_hint'), [$mac])
            ->when($keepScreen, fn ($q) => $q->whereKeyNot($keepScreen->id))
            ->get();

        foreach ($screens as $screen) {
            $this->unlinkScreen->handle($screen, $tenantId, $actorUserId);
            $released++;
        }

        return $released;
    }
}
