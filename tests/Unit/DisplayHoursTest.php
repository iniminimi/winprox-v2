<?php

declare(strict_types=1);

use App\Support\Screens\DisplayHours;
use Carbon\CarbonImmutable;

it('volgt de schermuren in Brussel, ook over middernacht', function () {
    $at = fn (string $utc) => CarbonImmutable::parse($utc);

    // Geen of gelijke uren: altijd aan.
    expect(DisplayHours::contains(null, null, $at('2026-12-14T03:00:00Z')))->toBeTrue()
        ->and(DisplayHours::contains('08:00:00', '08:00:00', $at('2026-12-14T03:00:00Z')))->toBeTrue();

    // 07:00-19:00, winter (UTC+1).
    expect(DisplayHours::contains('07:00:00', '19:00:00', $at('2026-12-14T06:00:00Z')))->toBeTrue()
        ->and(DisplayHours::contains('07:00:00', '19:00:00', $at('2026-12-14T05:59:00Z')))->toBeFalse()
        ->and(DisplayHours::contains('07:00:00', '19:00:00', $at('2026-12-14T18:00:00Z')))->toBeFalse();

    // Zomer (UTC+2): 05:00 UTC = 07:00 lokaal.
    expect(DisplayHours::contains('07:00', '19:00', $at('2026-07-01T05:00:00Z')))->toBeTrue();

    // Over middernacht: 22:00-06:00.
    expect(DisplayHours::contains('22:00', '06:00', $at('2026-12-14T23:30:00Z')))->toBeTrue()
        ->and(DisplayHours::contains('22:00', '06:00', $at('2026-12-14T12:00:00Z')))->toBeFalse();
});
