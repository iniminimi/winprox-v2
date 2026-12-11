<?php

declare(strict_types=1);

use App\Actions\Time\ResolveAbsenceDayMinutesAction;

it('volgt het weekpatroon op die weekdag', function () {
    $resolve = app(ResolveAbsenceDayMinutesAction::class);
    $pattern = [1 => 480, 2 => 480, 3 => 240, 4 => 480, 5 => 480, 6 => 0, 7 => 0];

    // 2026-09-23 = woensdag, 2026-09-26 = zaterdag.
    expect($resolve->handle($pattern, 2280, '2026-09-23'))->toBe(240)
        ->and($resolve->handle($pattern, 2280, '2026-09-26'))->toBe(0);
});

it('telt een ontbrekende weekdag in een patroon als 0, ook met contract', function () {
    $resolve = app(ResolveAbsenceDayMinutesAction::class);

    expect($resolve->handle([1 => 456], 2280, '2026-09-22'))->toBe(0);
});

it('valt zonder patroon terug op de standaardverdeling van het contract', function () {
    $resolve = app(ResolveAbsenceDayMinutesAction::class);

    expect($resolve->handle([], 2280, '2026-09-21'))->toBe(456)
        ->and($resolve->handle([], 2280, '2026-09-27'))->toBe(0);
});

it('telt 0 zonder patroon en zonder contract', function () {
    $resolve = app(ResolveAbsenceDayMinutesAction::class);

    expect($resolve->handle([], null, '2026-09-21'))->toBe(0)
        ->and($resolve->handle([], 0, '2026-09-21'))->toBe(0);
});
