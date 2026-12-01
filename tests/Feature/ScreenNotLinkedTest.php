<?php

declare(strict_types=1);

use App\Actions\Locations\DeleteUnitAction;
use App\Actions\Screens\EnableSenseOnScreenAction;
use App\Actions\Screens\EnsureClockScreenAction;
use App\Actions\Screens\EnsureUnitScreenAction;
use App\Actions\Screens\PruneOrphanScreenImagesAction;
use App\Actions\Screens\UpdateScreenScheduleAction;
use App\Actions\Time\UpdateClockDisplayScheduleAction;
use App\Livewire\Screens\Pair;
use App\Models\ClockDisplayImage;
use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

function notLinkedUnit(Tenant $tenant): Unit
{
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);

    return Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
}

it('toont bij een unit zonder gekoppeld scherm alleen Koppelen', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);
    $unit = notLinkedUnit($tenant);

    $this->actingAs($admin)
        ->get(route('screens.pair', $unit))
        ->assertOk()
        ->assertSee(__('screen.code.first'))
        ->assertSee(__('screen.code.title'))
        ->assertDontSee(__('screen.sense.hint'))
        ->assertDontSee(__('time.clock_displays.schedule.hint'))
        ->assertDontSee(__('screen.qr.hint'));

    $screen = app(EnsureUnitScreenAction::class)->handle($unit, (int) $tenant->id);
    $screen->forceFill(['paired_at' => now(), 'device_hint' => 'D1S-test'])->save();

    $this->actingAs($admin)
        ->get(route('screens.pair', $unit))
        ->assertOk()
        ->assertDontSee(__('screen.code.first'))
        ->assertSee(__('screen.sense.hint'))
        ->assertSee(__('time.clock_displays.schedule.title'));
});

it('weigert scherminstellingen zolang er geen scherm gekoppeld is', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $unit = notLinkedUnit($tenant);
    $screen = app(EnsureUnitScreenAction::class)->handle($unit, (int) $tenant->id);

    expect(fn () => app(UpdateScreenScheduleAction::class)
        ->handle($screen, (int) $tenant->id, null, '07:00', '18:00'))
        ->toThrow(InvalidArgumentException::class, 'display_not_linked');

    $point = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    expect(fn () => app(UpdateClockDisplayScheduleAction::class)
        ->handle($point, (int) $tenant->id, null, '07:00', '18:00'))
        ->toThrow(InvalidArgumentException::class, 'display_not_linked');
});

it('toont bij een clock point zonder gekoppeld scherm alleen Koppelen', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);
    $point = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($admin)
        ->get(route('time.clock-displays.pair', $point))
        ->assertOk()
        ->assertSee(__('screen.code.first'))
        ->assertDontSee(__('screen.sense.hint'))
        ->assertDontSee(__('time.clock_displays.schedule.hint'));
});

it('zet Sense pas aan zodra er een scherm gekoppeld is', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $unitScreen = app(EnsureUnitScreenAction::class)->handle(notLinkedUnit($tenant), (int) $tenant->id);

    expect(fn () => app(EnableSenseOnScreenAction::class)->handle($unitScreen, (int) $tenant->id))
        ->toThrow(InvalidArgumentException::class, 'display_not_linked');
    expect($unitScreen->fresh()->has_sense)->toBeFalse();

    $point = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $clockScreen = app(EnsureClockScreenAction::class)->handle($point);

    expect(fn () => app(EnableSenseOnScreenAction::class)->handle($clockScreen, (int) $tenant->id))
        ->toThrow(InvalidArgumentException::class, 'display_not_linked');
    expect($clockScreen->fresh()->has_sense)->toBeFalse();
});

it('meldt eerst koppelen als Sense aangezet wordt via een oude open pagina', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);
    $unit = notLinkedUnit($tenant);

    Livewire::actingAs($admin)
        ->test(Pair::class, ['unit' => $unit])
        ->call('toggleSense')
        ->assertSee(__('screen.code.first'));

    expect($unit->fresh()->screen?->has_sense)->toBeFalsy();
});

it('wist de screensaverfoto\'s van een unit mee en ruimt weesfoto\'s op', function () {
    Storage::fake('public');
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $unit = notLinkedUnit($tenant);
    $screen = app(EnsureUnitScreenAction::class)->handle($unit, (int) $tenant->id);

    $path = 'clock-display-album/screen-'.$screen->id.'/foto.jpg';
    Storage::disk('public')->put($path, 'x');
    ClockDisplayImage::query()->create([
        'tenant_id' => $tenant->id,
        'screen_id' => $screen->id,
        'path' => $path,
        'sort_order' => 0,
    ]);

    app(DeleteUnitAction::class)->handle($unit);
    Storage::disk('public')->assertMissing($path);

    $kept = 'clock-display-album/global/blijft.jpg';
    $orphan = 'clock-display-album/screen-999/wees.jpg';
    Storage::disk('public')->put($kept, 'x');
    Storage::disk('public')->put($orphan, 'x');
    ClockDisplayImage::query()->create([
        'tenant_id' => $tenant->id,
        'path' => $kept,
        'sort_order' => 0,
    ]);

    $dry = app(PruneOrphanScreenImagesAction::class)->handle(false);
    expect($dry['files'])->toBe([$orphan]);
    Storage::disk('public')->assertExists($orphan);

    app(PruneOrphanScreenImagesAction::class)->handle(true);
    Storage::disk('public')->assertMissing($orphan);
    Storage::disk('public')->assertExists($kept);
});
