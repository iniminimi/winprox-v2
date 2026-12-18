<?php

use App\Models\ClockPoint;
use App\Models\Screen;
use App\Support\Screens\ScreenQr;
use App\Support\Time\ClockDisplayQr;

function windowTestClockPoint(): ClockPoint
{
    $point = ClockPoint::factory()->create();
    $point->forceFill([
        'display_id' => str_repeat('d', 24),
        'display_secret' => 'window-test-secret',
    ])->save();

    return $point->refresh();
}

it('wisselt de klokscherm-QR standaard om de 10 minuten', function () {
    expect(ClockDisplayQr::windowSeconds())->toBe(600)
        ->and(ScreenQr::windowSeconds(new Screen(['clock_point_id' => 1])))->toBe(600)
        ->and(ScreenQr::windowSeconds(new Screen(['clock_point_id' => null])))->toBe(ScreenQr::WINDOW_UNIT);
});

it('aanvaardt een scherm-QR het hele venster plus een minuut speling, daarna niet meer', function () {
    $point = windowTestClockPoint();
    $start = 600 * 2_950_000; // begin van een venster
    $dyn = ClockDisplayQr::dynFor($point->display_secret, intdiv($start, 600));

    expect(ClockDisplayQr::matches($point, $dyn, $start - 59))->toBeTrue()   // klok van het scherm loopt voor
        ->and(ClockDisplayQr::matches($point, $dyn, $start + 300))->toBeTrue()
        ->and(ClockDisplayQr::matches($point, $dyn, $start + 600 + 59))->toBeTrue() // scan net na de wissel
        ->and(ClockDisplayQr::matches($point, $dyn, $start + 600 + 61))->toBeFalse()
        ->and(ClockDisplayQr::matches($point, $dyn, $start + 3600))->toBeFalse()
        ->and(ClockDisplayQr::matches($point, $dyn, $start - 61))->toBeFalse();
});

it('aanvaardt een 30-secondencode van een net herstart scherm nog even', function () {
    $point = windowTestClockPoint();
    $now = 600 * 2_950_000 + 123;
    $old = ClockDisplayQr::dynFor($point->display_secret, intdiv($now, 30));

    expect(ClockDisplayQr::matches($point, $old, $now))->toBeTrue()
        ->and(ClockDisplayQr::matches($point, $old, $now + 30 + 61))->toBeFalse();
});

it('volgt de instelling: scherm en server rekenen met hetzelfde venster', function () {
    config(['time.display_window_seconds' => 120]);
    $point = windowTestClockPoint();
    $now = 120 * 14_000_000 + 10;
    $dyn = ClockDisplayQr::dynFor($point->display_secret, intdiv($now, 120));

    expect(ClockDisplayQr::windowSeconds())->toBe(120)
        ->and(ClockDisplayQr::matches($point, $dyn, $now + 100))->toBeTrue()
        ->and(ClockDisplayQr::matches($point, $dyn, $now + 300))->toBeFalse();
});
