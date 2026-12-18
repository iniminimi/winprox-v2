<?php

declare(strict_types=1);

use App\Actions\Time\ClockInAction;
use App\Livewire\Public\TimePortal;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkShift;
use App\Support\Portal\ClockPointScanGrant;
use App\Support\Tenancy;
use App\Support\Time\ClockDisplayQr;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

function punchScanTenant(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'punch-scan-'.$tenant->id,
    ]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);

    return [$tenant, $clockPoint, $worker];
}

function signInPunchScanWorker(ClockPoint $clockPoint): mixed
{
    return Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon');
}

it('klokt niet in bij aanmelden en wel na een tik op inklokken', function () {
    [$tenant, $clockPoint, $worker] = punchScanTenant();

    $portal = signInPunchScanWorker($clockPoint)
        ->assertSee(__('time.portal.now.status_out'), false)
        ->assertDontSee(__('time.portal.clock.scan_to_clock_in'), false);

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeFalse()
        ->and(ClockPointScanGrant::isValid($clockPoint->id))->toBeTrue();

    $portal->call('clockIn')
        ->assertSet('flashMessage', __('time.portal.clock.clocked_in_at_tenant', [
            'tenant' => $tenant->name,
            'time' => now()->format('H:i'),
        ]))
        ->assertDontSee(__('time.portal.clock.scan_to_clock_in'), false);

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeTrue()
        ->and(ClockPointScanGrant::isValid($clockPoint->id))->toBeFalse();
});

it('prikt niet bij alleen identificeren zonder verificatie', function () {
    [, $clockPoint, $worker] = punchScanTenant();

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker');

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeFalse()
        ->and(ClockPointScanGrant::isValid($clockPoint->id))->toBeTrue();
});

it('weigert een tweede prik op dezelfde open tab zonder nieuwe scan', function () {
    [, $clockPoint, $worker] = punchScanTenant();

    signInPunchScanWorker($clockPoint)
        ->call('clockIn')
        ->call('clockIn')
        ->assertSet('flashMessage', __('time.portal.errors.already_clocked_in'))
        ->call('clockOut')
        ->assertSet('flashMessage', __('time.portal.errors.scan_required'));

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeTrue();
});

it('laat uitklokken na een nieuwe QR-scan', function () {
    [, $clockPoint, $worker] = punchScanTenant();

    signInPunchScanWorker($clockPoint)->call('clockIn');

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->call('clockOut')
        ->assertSet('flashMessage', __('time.portal.clock.clocked_out_at', ['time' => now()->format('H:i')]))
        ->assertSee(__('time.portal.clock.clocked_out_at', ['time' => now()->format('H:i')]), false)
        ->assertDontSee(__('time.portal.clock.not_clocked_in'), false)
        ->assertDontSee(__('time.portal.clock.scan_to_clock_in'), false);

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeFalse();
});

it('toont na een nieuwe scan opnieuw inklokken bij een afgesloten dienst', function () {
    [, $clockPoint, $worker] = punchScanTenant();

    signInPunchScanWorker($clockPoint)->call('clockIn');

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->call('clockOut')
        ->assertSet('flashMessage', __('time.portal.clock.clocked_out_at', ['time' => now()->format('H:i')]));

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertSee(__('time.portal.clock.clocked_out_at', ['time' => now()->format('H:i')]), false)
        ->assertSee(__('time.portal.clock.in'), false)
        ->assertDontSee(__('time.portal.clock.not_clocked_in'), false)
        ->assertDontSee(__('time.portal.clock.scan_to_clock_in'), false);

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeFalse();
});

it('toont een korte scan-hint als de grant opgebruikt is en er nog geen dienst is', function () {
    [, $clockPoint, $worker] = punchScanTenant();

    $portal = Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token]);
    ClockPointScanGrant::consume($clockPoint->id);

    $portal
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->call('$refresh')
        ->assertSee(__('time.portal.now.status_out'), false)
        ->assertSee(__('time.portal.clock.in'), false)
        ->assertSeeHtml('wpPortalQrScanner')
        ->assertSeeHtml('left: 0', false);

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeFalse();
});

it('toont de in-portal scan-knop wanneer er geen scan-grant is', function () {
    [, $clockPoint, $worker] = punchScanTenant();

    $portal = Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token]);
    ClockPointScanGrant::consume($clockPoint->id);

    $portal
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->call('$refresh')
        ->assertSee(__('time.portal.clock.in'), false)
        ->assertSeeHtml('wpPortalQrScanner');
});

it('verbergt de scan-knop zolang er een geldige scan-grant is', function () {
    [, $clockPoint] = punchScanTenant();

    signInPunchScanWorker($clockPoint)
        ->assertSee(__('time.portal.clock.in'), false)
        ->assertSeeHtml('x-show="direct || left > 0"', false)
        ->assertSeeHtml('x-show="!direct && left <= 0"', false);
});

it('laat een prik nog toe binnen twee minuten na de scan', function () {
    [, $clockPoint, $worker] = punchScanTenant();

    $portal = signInPunchScanWorker($clockPoint);

    $this->travel(90)->seconds();

    $portal->call('clockIn');

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeTrue()
        ->and(ClockPointScanGrant::isValid($clockPoint->id))->toBeFalse();
});

it('prikt niet in wanneer de scan-grant verlopen is', function () {
    [, $clockPoint, $worker] = punchScanTenant();

    $portal = Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token]);

    $this->travel(3)->minutes();

    $portal
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->call('clockIn')
        ->assertSet('flashMessage', __('time.portal.errors.scan_required'));

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeFalse();
});

it('laat pauzes zonder nieuwe scan', function () {
    [, $clockPoint, $worker] = punchScanTenant();

    $portal = signInPunchScanWorker($clockPoint)
        ->call('clockIn')
        ->assertSet('flashMessage', __('time.portal.clock.clocked_in_at_tenant', [
            'tenant' => $clockPoint->tenant->name,
            'time' => now()->format('H:i'),
        ]));

    $portal->call('startBreak')
        ->assertSet('flashMessage', __('time.portal.break_started'));

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->first()?->openBreak)->not->toBeNull();
});

it('verplaatst een open dienst na een scan op een andere Clock Point', function () {
    [$tenant, $clockA, $worker] = punchScanTenant();
    $clockB = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'punch-scan-b-'.$tenant->id,
    ]);

    app(ClockInAction::class)->handle($worker, $clockA);

    $portal = Livewire::test(TimePortal::class, ['token' => $clockB->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->call('transferToThisClockPoint')
        ->assertSet('flashMessage', __('time.portal.transferred'));

    $portal->call('clockOut')
        ->assertSet('flashMessage', __('time.portal.errors.scan_required'));

    expect((int) WorkShift::query()->where('worker_id', $worker->id)->open()->value('presence_clock_point_id'))
        ->toBe($clockB->id);
});

it('biedt verplaatsen pas na een verse scan; aanmelden alleen biedt uitklokken', function () {
    [$tenant, $clockA, $worker] = punchScanTenant();
    $clockB = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'punch-scan-neutral-b-'.$tenant->id,
    ]);

    app(ClockInAction::class)->handle($worker, $clockA);

    // Aangemeld op B zónder verse scan (bv. startscherm van een eerdere QR):
    // gewoon "ingeklokt", geen "andere prikklok", neutrale Uitklokken.
    $portal = Livewire::test(TimePortal::class, ['token' => $clockB->qr_token]);
    ClockPointScanGrant::consume($clockB->id);

    $portal->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->assertDontSee(__('time.portal.now.status_elsewhere'), false)
        ->assertDontSee(__('time.portal.clock.elsewhere_body'), false)
        ->assertSee(__('time.portal.now.status_in', ['time' => now()->format('H:i')]), false)
        ->assertSee(__('time.portal.clock.out'), false)
        ->assertDontSee(__('time.portal.clock.transfer_here'), false);

    // Verse QR-scan op B → wél elders + verplaats-actie.
    signInPunchScanWorker($clockB)
        ->assertSee(__('time.portal.now.status_elsewhere'), false)
        ->assertSee(__('time.portal.clock.transfer_here'), false);
});

it('behandelt een tweede Clock Point op dezelfde vestiging niet als elders', function () {
    [$tenant, , $worker] = punchScanTenant();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $clockA = ClockPoint::factory()->forLocation($location)->create([
        'qr_token' => 'same-site-a-'.$tenant->id,
    ]);
    $clockB = ClockPoint::factory()->forLocation($location)->create([
        'qr_token' => 'same-site-b-'.$tenant->id,
    ]);

    app(ClockInAction::class)->handle($worker, $clockA);

    Livewire::test(TimePortal::class, ['token' => $clockB->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->assertDontSee(__('time.portal.clock.elsewhere_body'), false)
        ->call('clockIn')
        ->assertSet('flashMessage', __('time.portal.errors.already_clocked_in'));

    $shift = WorkShift::query()->where('worker_id', $worker->id)->open()->first();
    expect((int) $shift->presence_clock_point_id)->toBe($clockA->id)
        ->and($shift->location_hops)->toBeEmpty();
});

it('blijft een open dienst op een andere vestiging als elders markeren', function () {
    [$tenant, , $worker] = punchScanTenant();
    $locA = Location::factory()->create(['tenant_id' => $tenant->id]);
    $locB = Location::factory()->create(['tenant_id' => $tenant->id]);
    $clockA = ClockPoint::factory()->forLocation($locA)->create([
        'qr_token' => 'diff-site-a-'.$tenant->id,
    ]);
    $clockB = ClockPoint::factory()->forLocation($locB)->create([
        'qr_token' => 'diff-site-b-'.$tenant->id,
    ]);

    app(ClockInAction::class)->handle($worker, $clockA);

    Livewire::test(TimePortal::class, ['token' => $clockB->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->assertSee(__('time.portal.clock.elsewhere_body'), false);
});

it('behandelt een Clock Point zonder vestiging via de punt-vergelijking', function () {
    [$tenant, , $worker] = punchScanTenant();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $clockLocated = ClockPoint::factory()->forLocation($location)->create([
        'qr_token' => 'located-'.$tenant->id,
    ]);
    $clockUnlocated = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'unlocated-'.$tenant->id,
    ]);

    app(ClockInAction::class)->handle($worker, $clockLocated);

    Livewire::test(TimePortal::class, ['token' => $clockUnlocated->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->assertSee(__('time.portal.clock.elsewhere_body'), false);
});

it('behandelt gelijknamige prikklokken zonder vestiging als dezelfde plek', function () {
    [$tenant, , $worker] = punchScanTenant();
    $clockA = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Duinhummeltjes Prikklok',
        'qr_token' => 'same-name-a-'.$tenant->id,
    ]);
    $clockB = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Duinhummeltjes Prikklok',
        'qr_token' => 'same-name-b-'.$tenant->id,
    ]);

    app(ClockInAction::class)->handle($worker, $clockA);

    Livewire::test(TimePortal::class, ['token' => $clockB->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->assertDontSee(__('time.portal.clock.elsewhere_body'), false)
        ->assertSee(__('time.portal.now.status_in', ['time' => now()->format('H:i')]), false);
});

it('vuurt na een in-portal scan meteen de pendende prik af', function () {
    [, $clockPoint] = punchScanTenant();
    $clockPoint->update(['qr_token' => str_repeat('c', 40)]);

    signInPunchScanWorker($clockPoint);

    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1')
        ->get(route('public.time-portal', $clockPoint->qr_token).'?scan_punch=clockIn')
        ->assertOk()
        ->assertSeeHtml('autoPunch: true');
});

it('vuurt zonder de scan-markering van de in-portal scanner niet automatisch', function () {
    [, $clockPoint] = punchScanTenant();
    $clockPoint->update(['qr_token' => str_repeat('c', 40)]);

    signInPunchScanWorker($clockPoint);

    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1')
        ->get(route('public.time-portal', $clockPoint->qr_token))
        ->assertOk()
        ->assertSeeHtml('autoPunch: false');
});

it('vuurt geen andere prik af dan de gescande intentie', function () {
    [, $clockPoint, $worker] = punchScanTenant();
    $clockPoint->update(['qr_token' => str_repeat('c', 40)]);

    app(ClockInAction::class)->handle($worker, $clockPoint);
    signInPunchScanWorker($clockPoint);

    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1')
        ->get(route('public.time-portal', $clockPoint->qr_token).'?scan_punch=clockIn')
        ->assertOk()
        ->assertSeeHtml('autoPunch: false');

    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1')
        ->get(route('public.time-portal', $clockPoint->qr_token).'?scan_punch=clockOut')
        ->assertOk()
        ->assertSeeHtml('autoPunch: true');
});

it('negeert een ongeldige scan-markering', function () {
    [, $clockPoint] = punchScanTenant();
    $clockPoint->update(['qr_token' => str_repeat('c', 40)]);

    signInPunchScanWorker($clockPoint);

    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1')
        ->get(route('public.time-portal', $clockPoint->qr_token).'?scan_punch=signOut')
        ->assertOk()
        ->assertSeeHtml('autoPunch: false');
});

it('houdt het portaal bruikbaar nadat de roterende scherm-token is verlopen', function () {
    [, $clockPoint] = punchScanTenant();
    $clockPoint->forceFill([
        'display_id' => str_repeat('a', 24),
        'display_secret' => 'entry-grant-display-secret',
    ])->save();
    $clockPoint->refresh();

    $displayToken = ClockDisplayQr::tokenFor($clockPoint, ClockDisplayQr::currentWindow());
    expect($displayToken)->not->toBeNull();

    $portal = Livewire::test(TimePortal::class, ['token' => $displayToken])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon');

    $this->travel(5)->minutes();

    $portal->call('$refresh')
        ->assertSee(__('time.portal.now.status_out'), false);
});

it('vraagt op een computer om de aanmeldlink op een gsm te openen', function () {
    [, $clockPoint] = punchScanTenant();
    $clockPoint->update(['qr_token' => str_repeat('c', 32)]);

    $desktop = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
    $phone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';

    $this->withHeader('User-Agent', $desktop)
        ->get(route('public.time-portal.cp', $clockPoint->qr_token))
        ->assertOk()
        ->assertSee(__('time.portal.desktop.title'))
        ->assertSee(__('time.portal.desktop.body'))
        ->assertDontSee(__('time.portal.title'), false);

    $this->withHeader('User-Agent', $phone)
        ->get(route('public.time-portal.cp', $clockPoint->qr_token))
        ->assertOk()
        ->assertSee(__('time.portal.title'))
        ->assertDontSee(__('time.portal.desktop.title'), false);

    $this->withHeader('User-Agent', $desktop)
        ->get(route('public.time-portal', $clockPoint->qr_token))
        ->assertOk()
        ->assertSee(__('time.portal.desktop.title'))
        ->assertDontSee(__('time.portal.title'), false);

    $tablet = 'Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
    $this->withHeader('User-Agent', $tablet)
        ->get(route('public.time-portal', $clockPoint->qr_token))
        ->assertOk()
        ->assertSee(__('time.portal.desktop.title'), false);
});

it('geeft een scan op de sticker en niet op de aanmeldlink', function () {
    [, $clockPoint] = punchScanTenant();
    $clockPoint->update(['qr_token' => str_repeat('b', 32)]);

    $phone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';

    $this->withHeader('User-Agent', $phone)
        ->get(route('public.time-portal.cp', $clockPoint->qr_token))
        ->assertOk();
    expect(ClockPointScanGrant::isValid($clockPoint->id))->toBeFalse();

    $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36')
        ->get(route('public.time-portal', $clockPoint->qr_token))
        ->assertOk();
    expect(ClockPointScanGrant::isValid($clockPoint->id))->toBeFalse();

    $this->withHeader('User-Agent', $phone)
        ->get(route('public.time-portal', $clockPoint->qr_token))
        ->assertOk();
    expect(ClockPointScanGrant::isValid($clockPoint->id))->toBeTrue();
});

it('laat checkmate inklokken zonder scan', function () {
    [$tenant, $clockPoint, $worker] = punchScanTenant();
    $tenant->update(['checkmate_mode' => true]);

    $portal = signInPunchScanWorker($clockPoint);
    ClockPointScanGrant::consume($clockPoint->id);

    $portal->call('clockIn')
        ->assertSet('flashMessage', __('time.portal.clock.clocked_in_at_tenant', [
            'tenant' => $tenant->name,
            'time' => now()->format('H:i'),
        ]));

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeTrue();
});

it('vervangt het adres van een scherm-QR door de vaste link, zodat herladen geen verlopen QR opent', function () {
    [, $clockPoint] = punchScanTenant();
    $clockPoint->forceFill([
        'qr_token' => str_repeat('h', 40),
        'display_id' => str_repeat('b', 24),
        'display_secret' => 'canonical-display-secret',
    ])->save();
    $clockPoint->refresh();
    $phone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
    $home = route('public.time-portal.cp', $clockPoint->qr_token);

    $displayToken = ClockDisplayQr::tokenFor($clockPoint, ClockDisplayQr::currentWindow());
    $this->withHeader('User-Agent', $phone)
        ->get(route('public.time-portal', $displayToken))
        ->assertOk()
        ->assertSee('history.replaceState(history.state, \'\', '.\Illuminate\Support\Js::from($home).')', false);

    // De vaste sticker zelf en de aanmeldlink hoeven niets te vervangen.
    $this->withHeader('User-Agent', $phone)
        ->get(route('public.time-portal', $clockPoint->qr_token))
        ->assertOk()
        ->assertDontSee('history.replaceState', false);
    $this->withHeader('User-Agent', $phone)
        ->get($home)
        ->assertOk()
        ->assertDontSee('history.replaceState', false);
});

it('logt dezelfde verlopen scherm-QR binnen een minuut maar één keer', function () {
    [, $clockPoint] = punchScanTenant();
    $clockPoint->forceFill([
        'qr_token' => str_repeat('h', 40),
        'display_id' => str_repeat('c', 24),
        'display_secret' => 'expired-display-secret',
    ])->save();
    $clockPoint->refresh();
    $phone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
    $expired = ClockDisplayQr::tokenFor($clockPoint, ClockDisplayQr::currentWindow() - 100);
    $count = fn () => \App\Models\AuditLog::query()->withoutGlobalScopes()->where('action', 'clock_point.qr_blocked')->count();

    $this->withHeader('User-Agent', $phone)->get(route('public.time-portal', $expired))->assertNotFound();
    $this->withHeader('User-Agent', $phone)->get(route('public.time-portal', $expired))->assertNotFound();
    expect($count())->toBe(1);

    $this->travel(2)->minutes();
    $this->withHeader('User-Agent', $phone)->get(route('public.time-portal', $expired))->assertNotFound();
    expect($count())->toBe(2);
});
