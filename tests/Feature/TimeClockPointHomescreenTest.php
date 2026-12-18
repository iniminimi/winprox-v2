<?php

declare(strict_types=1);

use App\Livewire\Public\TimePortal;
use App\Livewire\Time\ClockPointsIndex;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use App\Support\Time\ClockDisplayQr;
use Livewire\Livewire;

beforeEach(function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1');
});

afterEach(fn () => Tenancy::forget());

function homescreenClockPointSetup(array $clockPointAttrs = []): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'role' => User::ROLE_ADMIN,
    ]);
    $clockPoint = ClockPoint::factory()->create(array_merge([
        'tenant_id' => $tenant->id,
        'name' => 'Magazijn',
    ], $clockPointAttrs));

    return [$tenant, $admin, $clockPoint];
}

it('laat een nieuw clock point aanmaken', function () {
    [$tenant, $admin] = homescreenClockPointSetup();
    $location = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->call('openCreate')
        ->set('name', 'Thuisstart')
        ->set('locationId', $location->id)
        ->call('save')
        ->assertHasNoErrors();

    $created = ClockPoint::query()->where('name', 'Thuisstart')->first();
    expect($created)->not->toBeNull()
        ->and($created->homescreen_shortcut)->toBeFalse();
});

it('toont het WinProx-icoon op elk clock point', function () {
    [, , $clockPoint] = homescreenClockPointSetup();

    expect($clockPoint->homescreen_shortcut)->toBeFalse();

    $html = $this->get('/time/'.$clockPoint->qr_token)
        ->assertOk()
        ->assertSee('manifest.webmanifest', false)
        ->assertSee('data-wp-homescreen-install', false)
        ->getContent();

    expect($html)->toContain('<div wire:snapshot=')
        ->and($html)->not->toContain('<script wire:snapshot');

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertSeeHtml('data-wp-homescreen-install')
        ->assertSeeHtml('wp-homescreen-shortcut__add')
        ->assertSee(__('time.portal.homescreen.title'), false);
});

it('toont de hulp-assistent op het clock point zolang de proef aan staat', function () {
    [, , $clockPoint] = homescreenClockPointSetup();

    $this->get('/time/'.$clockPoint->qr_token)
        ->assertOk()
        ->assertSee('id="wp-help-chat-panel"', false);

    config(['portal.assistant_enabled' => false]);

    $this->get('/time/'.$clockPoint->qr_token)
        ->assertOk()
        ->assertDontSee('id="wp-help-chat-panel"', false);
});

it('laat de hulp-assistent de nieuwe taal volgen als je op het portaal een andere taal kiest', function () {
    [, , $clockPoint] = homescreenClockPointSetup();

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->call('switchLocale', 'ro')
        ->assertDispatched('portal-locale-changed');
});

it('opent de startscherm-hulp op elk clock point', function () {
    [, , $clockPoint] = homescreenClockPointSetup();

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->call('openHomescreenHelp')
        ->assertSet('homescreenHelpOpen', true)
        ->assertSee(__('time.portal.homescreen.help_title'), false)
        ->assertSee(__('time.portal.homescreen.help_ios_1'), false)
        ->assertSee(__('time.portal.homescreen.help_android'), false)
        ->assertSee(__('time.portal.homescreen.help_done'), false)
        ->assertDontSee(__('time.portal.homescreen.help_push_title'), false)
        ->assertDontSeeHtml('data-wp-homescreen-stale')
        ->assertDontSee('Oud icoon?', false)
        ->call('closeHomescreenHelp')
        ->assertSet('homescreenHelpOpen', false);
});

it('toont het startscherm-icoon ook na aanmelden', function () {
    [$tenant, , $clockPoint] = homescreenClockPointSetup();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);

    config(['push.public_key' => 'test-public']);

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertSeeHtml('data-wp-homescreen-install')
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->assertSeeHtml('data-wp-homescreen-install')
        ->assertSee(__('time.portal.homescreen.help_push_title'), false)
        ->assertSee(__('time.portal.push.decline'), false)
        ->assertSeeHtml('wp-portal-push-quiet')
        ->assertDontSeeHtml('data-wp-homescreen-stale')
        ->assertDontSeeHtml('<h1 class="wp-page-title">'.e(__('time.portal.title')).'</h1>');
});

it('zet het hulpvenster voor geblokkeerde meldingen buiten de knipperende push-kaart', function () {
    [$tenant, , $clockPoint] = homescreenClockPointSetup();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);

    config(['push.public_key' => 'test-public']);

    $component = Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->assertSee(__('time.portal.push.blocked_android_chrome'), false)
        ->assertSee(__('time.portal.push.blocked_still'), false)
        ->assertSee(__('time.portal.push.subscribe_failed'), false);

    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8"?>'.$component->html());
    libxml_clear_errors();
    $xpath = new DOMXPath($dom);

    expect($xpath->query('//*[@data-wp-push-help]')->length)->toBe(1)
        ->and($xpath->query('//*[contains(@class, "wp-card--prio-pulse")]//*[@data-wp-push-help]')->length)->toBe(0)
        ->and($xpath->query('//*[@data-wp-push-help and contains(@class, "wp-modal")]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-wp-push-help]//*[@data-wp-push-still]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-wp-push-help]//*[@data-wp-push-retry]')->length)->toBe(1);
});

it('geeft bij Opnieuw controleren altijd zichtbare feedback', function () {
    $script = file_get_contents(resource_path('js/portal-push.js'));

    expect($script)
        ->toContain('function retryPermission()')
        ->toContain("showElement('[data-wp-push-still]', true)")
        ->toContain("showElement('[data-wp-push-error]', true)")
        ->toContain('console.error(')
        ->toContain('function stillCurrent(attempt)')
        ->toContain('subscribeError || readDeclined()');
});

it('stuurt een push-abonnement dat de server al heeft niet opnieuw door', function () {
    $script = file_get_contents(resource_path('js/portal-push.js'));
    $view = file_get_contents(resource_path('views/livewire/public/time-portal.blade.php'));

    expect($script)
        ->toContain('async function endpointHash(endpoint)')
        ->toContain("hash === (root.dataset.endpointHash || '')")
        ->and($view)->toContain('data-endpoint-hash="{{ $pushEndpointHash');
});

it('vertaalt de nieuwe meldingshulp in elke portaaltaal', function (string $locale) {
    foreach (['blocked_android', 'blocked_android_chrome', 'blocked_still', 'subscribe_failed'] as $key) {
        $value = __('time.portal.push.'.$key, [], $locale);
        expect($value)->not->toBe('time.portal.push.'.$key)->not->toBe('');
    }
    expect(__('time.portal.push.blocked_android_chrome', [], $locale))->toContain('winprox.app');
})->with(['nl', 'en', 'fr', 'de', 'es', 'it', 'pt', 'ro', 'pl']);

it('toont na Installeren en na appinstalled alleen het wachtscherm, nooit Klaar', function () {
    [, , $clockPoint] = homescreenClockPointSetup();

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertSeeHtml('wp-pwa-installing-title')
        ->assertSee(__('time.portal.homescreen.installing_title'), false)
        ->assertSee(__('time.portal.homescreen.installing_text'), false)
        ->assertDontSeeHtml('data-wp-pwa-open-done')
        ->assertDontSeeHtml('data-wp-pwa-open-dismiss');

    $script = file_get_contents(resource_path('js/homescreen-shortcut.js'));
    $accepted = substr_count($script, "if (choice.outcome === 'accepted') {
            showInstallingScreen();");
    $appInstalled = substr($script, strpos($script, "window.addEventListener('appinstalled'"));

    // Android Chrome vuurt appinstalled al terwijl de WebAPK nog gebouwd wordt: geen Klaar-scherm.
    expect($accepted)->toBe(2)
        ->and($script)->not->toContain("'done'")
        ->not->toContain('showInstalledScreen')
        ->and($appInstalled)->toContain("markHomescreenInstalled();
        // Also via the Chrome menu (no own prompt): the icon is still being built.
        showInstallingScreen();")
        ->toContain("markOpsInstalled();
        showInstallingScreen();");
});

it('houdt het installeer-wachtscherm vast zonder sluitknop, ook na herladen in dezelfde tab', function () {
    $script = file_get_contents(resource_path('js/homescreen-shortcut.js'));
    $timePortal = file_get_contents(resource_path('views/livewire/public/time-portal.blade.php'));
    $opsPortal = file_get_contents(resource_path('views/livewire/public/ops-portal.blade.php'));

    expect($script)->not->toContain('data-wp-pwa-open-dismiss')
        ->not->toContain('dismissOpenAppScreen')
        ->toContain("const INSTALLING_KEY = 'wp-pwa-installing';")
        ->toContain('window.sessionStorage.setItem(INSTALLING_KEY')
        ->toContain('function restoreInstallingScreen()')
        ->toContain("classList.contains('wp-homescreen-ios')")
        ->toContain('return !isStandaloneDisplay()')
        ->and(substr_count($script, 'restoreInstallingScreen();'))->toBe(2)
        ->and($timePortal)->not->toContain('data-wp-pwa-open-dismiss')
        ->and($opsPortal)->not->toContain('data-wp-pwa-open-dismiss');

    [, , $clockPoint] = homescreenClockPointSetup();
    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertSee(__('time.portal.homescreen.installing_title'), false)
        ->assertDontSeeHtml('data-wp-pwa-open-dismiss');
    expect(__('time.portal.homescreen.installing_title', [], 'nl'))->toBe('WinProx wordt geïnstalleerd')
        ->and(__('time.portal.homescreen.installing_text', [], 'nl'))->toBe('Sluit nu je browser. Zo kom je terug op je startscherm. Open WinProx daarna via het nieuwe WinProx-icoon (dat kan even duren).')
        ->and(__('ops.homescreen.installing_title', [], 'nl'))->toBe('WinProx OPS wordt geïnstalleerd');
});

it('vertaalt het installeer-wachtscherm in elke portaaltaal', function (string $locale) {
    foreach (['installing_title', 'installing_text'] as $key) {
        $value = __('time.portal.homescreen.'.$key, [], $locale);
        expect($value)->not->toBe('time.portal.homescreen.'.$key)->not->toBe('');
    }
    expect(__('time.portal.homescreen.installing_title', [], $locale))->toContain('WinProx')
        ->and(__('time.portal.homescreen.installing_text', [], $locale))->toContain('WinProx');
})->with(['nl', 'en', 'fr', 'de', 'es', 'it', 'pt', 'ro', 'pl']);

it('vertaalt het OPS-installeer-wachtscherm in elke beheertaal', function (string $locale) {
    foreach (['installing_title', 'installing_text'] as $key) {
        $value = __('ops.homescreen.'.$key, [], $locale);
        expect($value)->not->toBe('ops.homescreen.'.$key)->not->toBe('');
    }
    expect(__('ops.homescreen.installing_title', [], $locale))->toContain('WinProx OPS')
        ->and(__('ops.homescreen.installing_text', [], $locale))->toContain('WinProx OPS');
})->with(['nl', 'en', 'fr', 'de', 'es', 'it']);

it('levert een canoniek webmanifest per tenant', function () {
    [, , $clockPoint] = homescreenClockPointSetup();
    $home = route('public.time-portal.home', $clockPoint->tenant_id);
    $manifest = route('public.time-portal.tenant.manifest', $clockPoint->tenant_id);

    $this->get($manifest)
        ->assertOk()
        ->assertJsonPath('name', 'WinProx')
        ->assertJsonPath('display', 'standalone')
        ->assertJsonPath('background_color', '#ffffff')
        ->assertJsonPath('start_url', $home)
        ->assertJsonPath('id', $home)
        ->assertJsonPath('scope', rtrim(url('/'), '/').'/')
        ->assertJsonPath('handle_links', 'preferred')
        ->assertJsonPath('launch_handler.client_mode', 'navigate-existing')
        ->assertJsonPath('related_applications.0.platform', 'webapp')
        ->assertJsonPath('related_applications.0.url', $manifest)
        ->assertJsonPath('related_applications.0.id', $home)
        ->assertJsonPath('icons.0.purpose', 'any')
        ->assertJsonPath('icons.2.purpose', 'maskable')
        ->assertJsonPath('icons.3.purpose', 'maskable')
        ->assertJsonPath('icons.4.purpose', 'monochrome');

    // Per-token manifest-URL's verwijzen naar hetzelfde canonieke manifest.
    $this->get(route('public.time-portal.cp.manifest', $clockPoint->qr_token))
        ->assertRedirect($manifest);
    $this->get(route('public.time-portal.manifest', $clockPoint->qr_token))
        ->assertRedirect($manifest);

    // De vaste startpagina landt op een live Clock Point van de tenant.
    $this->get($home)->assertRedirect(route('public.time-portal.cp', $clockPoint->qr_token));
});

it('kiest een locatie-loos clock point als app-startpagina', function () {
    [$tenant, , $clockPoint] = homescreenClockPointSetup();

    $location = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint->forceFill(['location_id' => $location->id])->save();
    $free = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $this->get(route('public.time-portal.home', $tenant->id))
        ->assertRedirect(route('public.time-portal.cp', $free->qr_token));

    // Zonder actief Clock Point is er geen manifest en geen startpagina.
    ClockPoint::withoutGlobalScope('tenant')->update(['is_active' => false]);

    $this->get(route('public.time-portal.home', $tenant->id))->assertNotFound();
    $this->get(route('public.time-portal.tenant.manifest', $tenant->id))->assertNotFound();
});

it('opent het startscherm op de vaste aanmeldlink, ook vanaf een scherm-QR', function () {
    [, , $clockPoint] = homescreenClockPointSetup();
    $clockPoint->forceFill([
        'display_id' => str_repeat('a', 24),
        'display_secret' => 'display-secret-for-homescreen',
    ])->save();
    $clockPoint->refresh();

    $displayToken = ClockDisplayQr::tokenFor($clockPoint, ClockDisplayQr::currentWindow());
    $staleToken = $clockPoint->display_id.ClockDisplayQr::dynFor(
        $clockPoint->display_secret,
        ClockDisplayQr::currentWindow() - 5,
    );
    $home = route('public.time-portal.cp', $clockPoint->qr_token);
    $manifest = route('public.time-portal.tenant.manifest', $clockPoint->tenant_id);

    expect($displayToken)->not->toBeNull()->and($displayToken)->not->toBe($clockPoint->qr_token);

    // Ook een scherm-token verwijst naar het canonieke tenant-manifest.
    $this->get(route('public.time-portal.manifest', $displayToken))
        ->assertRedirect($manifest);

    $this->get('/time/'.$displayToken)
        ->assertOk()
        ->assertSee($manifest, false)
        ->assertDontSee('/time/'.$displayToken.'/manifest.webmanifest', false);

    $this->get('/cp/'.$staleToken)
        ->assertRedirect($home);

    $this->followingRedirects()
        ->get('/cp/'.$staleToken)
        ->assertOk()
        ->assertDontSee(__('qr.invalid.title'), false);

    $this->get('/time/'.$staleToken)
        ->assertNotFound()
        ->assertSee(__('qr.invalid.title'), false);
});

it('laat de service worker de PWA-start doorverwijzing aan de browser over', function () {
    $script = file_get_contents(public_path('sw-portal.js'));

    // Een zelf gevolgde (redirected) response bij een navigatie geeft ERR_FAILED.
    expect($script)
        ->toContain('return await fetch(request);')
        ->toContain("path.startsWith('/time-portal/')")
        ->not->toContain("redirect: 'follow'");
});
