<?php

use App\Livewire\Auth\Login;
use App\Livewire\Pages\Settings;
use App\Support\Qr\QrPrintablePageStockBackgroundCatalog;
use App\Support\TenantPortalBackground;
use App\Livewire\Pages\Team;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\InternalTeamTranslation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerDevice;
use App\Support\Tenancy;
use App\Mail\WelcomeAccountMail;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

it('beperkt de uitvoerders in een team tot de gekozen locatie', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $here = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Depot Noord']);
    $away = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Depot Zuid']);
    $atHere = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Nora',
        'last_name' => 'Noord',
    ]);
    $atHere->forceFill(['clocks_all_locations' => false])->save();
    $atHere->locations()->sync([$here->id]);
    $atAway = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Zora',
        'last_name' => 'Zuid',
    ]);
    $atAway->forceFill(['clocks_all_locations' => false])->save();
    $atAway->locations()->sync([$away->id]);
    Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Ada',
        'last_name' => 'Overal',
    ]);

    Livewire::actingAs($admin)
        ->test(Team::class, ['internalTeam' => $team])
        ->assertSee(__('team.workers_index.filters.all_locations'), false)
        ->assertSee('Nora Noord')
        ->assertSee('Zora Zuid')
        ->assertSee('Ada Overal')
        ->set('locationFilter', (string) $here->id)
        ->assertSee('Nora Noord')
        // Overal inklokken hoort bij elke vestiging.
        ->assertSee('Ada Overal')
        ->assertDontSee('Zora Zuid')
        ->assertSee(__('team.teams.worker_count', ['count' => 2]), false)
        ->assertDontSeeHtml('wire:click="deleteTeam('.$team->id.')"');
});

it('verbergt op de teamlijst teams zonder uitvoerder op de gekozen vestiging', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $here = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Depot Noord']);
    $matched = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ploeg Noord']);
    $matchedWorker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $matched->id,
        'first_name' => 'Nora',
        'last_name' => 'Noord',
    ]);
    $matchedWorker->forceFill(['clocks_all_locations' => false])->save();
    $matchedWorker->locations()->sync([$here->id]);
    $unassigned = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ploeg Vrij']);
    Worker::factory()->onlyAtLinkedLocations()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $unassigned->id,
        'first_name' => 'Nina',
        'last_name' => 'Nergens',
    ]);
    $floater = InternalTeam::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Invallers',
        'clocks_all_locations' => true,
    ]);
    Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $floater->id,
        'first_name' => 'Ivo',
        'last_name' => 'Invaller',
    ]);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->set('locationFilter', (string) $here->id)
        ->assertSee('Ploeg Noord')
        ->assertSee('Invallers')
        // Alleen een uitvoerder die nergens mag inklokken: team verborgen.
        ->assertDontSee('Ploeg Vrij')
        ->assertSee(__('team.teams.worker_count', ['count' => 1]), false)
        ->assertSee(route('team.show', ['internalTeam' => $matched, 'location' => $here->id]), false);
});

it('toont de startzin tot er een team is en daarna de beheerzin', function () {
    [$tenant, $admin] = tenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->assertSee(__('team.teams_page.subtitle'), false)
        ->assertDontSee(__('team.teams_page.subtitle_active'), false);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->assertSee(__('team.teams_page.subtitle_active'), false)
        ->assertDontSee(__('team.teams_page.subtitle'), false);
});

it('toont de briefing-afdrukknop op de teamspagina', function () {
    [, $admin] = tenantWithAdmin();

    $this->actingAs($admin)
        ->get(route('team.index', ['section' => 'teams']))
        ->assertOk()
        ->assertSee('wp-page-help-print', false)
        ->assertSee(__('page-help.modal.print'), false)
        ->assertSee(__('team.briefing'), false)
        ->assertSee(route('briefing.print'), false)
        ->assertDontSee(__('team.colleagues.title'), false);
});

it('verbergt de briefing-afdrukknop als meldingen en taken uit staan', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $tenant->update(['work_menu_issues_tasks_enabled' => false]);

    $this->actingAs($admin)
        ->get(route('team.index', ['section' => 'teams']))
        ->assertOk()
        ->assertDontSee(route('briefing.print'), false);
});

it('toont geen briefing op backoffice', function () {
    [, $admin] = tenantWithAdmin();

    $this->actingAs($admin)
        ->get(route('team.index', ['section' => 'backoffice']))
        ->assertOk()
        ->assertSee('images/icons/backoffice.png', false)
        ->assertSee(__('team.colleagues.title'), false)
        ->assertDontSee(__('team.briefing'), false);
});

// --- Collega-gebruikers (admin) -------------------------------------------

it('stelt een sterk wachtwoord voor bij een nieuwe gebruiker', function () {
    [, $admin] = tenantWithAdmin();

    $component = Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openCreateColleague')
        ->assertSee(__('team.colleagues.modal.suggest_password'));

    $password = $component->get('colleaguePassword');

    expect($password)->toBe($component->get('colleaguePasswordConfirmation'))
        ->and(strlen($password))->toBe(16)
        ->and($password)->toMatch('/[a-z]/')
        ->and($password)->toMatch('/[A-Z]/')
        ->and($password)->toMatch('/[2-9]/')
        ->and($password)->toMatch('/[!@#$%&*\-_+=?]/');

    $component->call('suggestColleaguePassword');

    expect($component->get('colleaguePassword'))->not->toBe('')
        ->and($component->get('colleaguePassword'))->toBe($component->get('colleaguePasswordConfirmation'));
});

it('laat een admin een collega-gebruiker aanmaken met set-wachtwoord-mail', function () {
    Mail::fake();
    [$tenant, $admin] = tenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openCreateColleague')
        ->set('colleagueName', 'Nieuwe Collega')
        ->set('colleagueEmail', 'collega@acme.test')
        ->set('colleagueLocale', 'nl')
        ->set('colleagueRole', User::ROLE_EMPLOYEE)
        ->set('colleaguePassword', 'wachtwoord123')
        ->set('colleaguePasswordConfirmation', 'wachtwoord123')
        ->set('colleagueSendAccountEmail', true)
        ->call('saveColleague')
        ->assertHasNoErrors();

    $user = User::where('email', 'collega@acme.test')->first();
    expect($user)->not->toBeNull()
        ->and($user->tenant_id)->toBe($tenant->id)
        ->and($user->role)->toBe(User::ROLE_EMPLOYEE)
        ->and($user->locale)->toBe('nl')
        ->and($user->is_active)->toBeTrue();

    Mail::assertSent(WelcomeAccountMail::class, fn (WelcomeAccountMail $mail): bool => $mail->hasTo('collega@acme.test'));
});

it('stuurt geen accountmail wanneer de checkbox uit staat', function () {
    Mail::fake();
    [, $admin] = tenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openCreateColleague')
        ->set('colleagueName', 'Zonder Mail')
        ->set('colleagueEmail', 'zonder-mail@acme.test')
        ->set('colleagueLocale', 'en')
        ->set('colleagueRole', User::ROLE_EMPLOYEE)
        ->set('colleaguePassword', 'wachtwoord123')
        ->set('colleaguePasswordConfirmation', 'wachtwoord123')
        ->set('colleagueSendAccountEmail', false)
        ->call('saveColleague')
        ->assertHasNoErrors();

    $user = User::where('email', 'zonder-mail@acme.test')->first();
    expect($user)->not->toBeNull()
        ->and($user->locale)->toBe('en');

    Mail::assertNothingSent();
});

it('laat een admin een collega bewerken en deactiveren', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $colleague = User::factory()->employee()->create(['tenant_id' => $tenant->id, 'name' => 'Oud']);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openEditColleague', $colleague->id)
        ->set('colleagueName', 'Nieuw')
        ->set('colleagueEmail', $colleague->email)
        ->set('colleagueLocale', 'fr')
        ->set('colleagueRole', User::ROLE_ADMIN)
        ->call('saveColleague')
        ->assertHasNoErrors();

    expect($colleague->fresh()->name)->toBe('Nieuw')
        ->and($colleague->fresh()->role)->toBe(User::ROLE_ADMIN)
        ->and($colleague->fresh()->locale)->toBe('fr');

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('setColleagueActive', $colleague->id, false);

    expect($colleague->fresh()->is_active)->toBeFalse();
});

it('verbergt de collega-sectie voor een medewerker op gebruikers', function () {
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($employee)
        ->test(Team::class)
        ->assertSee(__('team.teams.title'));
});

it('weigert dat een medewerker collega-gebruikers beheert', function () {
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($employee)
        ->test(Team::class)
        ->call('openCreateColleague')
        ->assertHasErrors(['colleagueCreate']);
});

it('toont gelokaliseerde bestandskiezer op instellingen', function () {
    [$tenant, $admin] = tenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->assertSee(__('common.file.browse'), false)
        ->assertSee(__('common.file.none_selected'), false)
        ->assertSee('wp-settings-section', false)
        ->assertSee(':aria-expanded="open"', false);
});

it('opent het organisatie-modal zonder qr-sticker preview in livewire state', function () {
    [$tenant, $admin] = tenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('openOrgModal')
        ->assertSet('showOrgModal', true)
        ->assertSet('qrStickerPreviewDataUrl', null);
});

it('laat een admin bedrijfsgegevens aanpassen via instellingen', function () {
    [$tenant, $admin] = tenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('orgName', 'Acme Holding')
        ->set('orgEmail', 'info@acme.test')
        ->set('orgPhone', '+32 50 00 00 00')
        ->set('orgStreet', 'Bosrandstraat')
        ->set('orgHouseNumber', '10')
        ->set('orgPostalCode', '8000')
        ->set('orgCity', 'Brugge')
        ->set('orgCountryCode', 'be')
        ->call('saveOrganisation')
        ->assertHasNoErrors();

    $fresh = $tenant->fresh();
    expect($fresh->name)->toBe('Acme Holding')
        ->and($fresh->email)->toBe('info@acme.test')
        ->and($fresh->phone)->toBe('+32 50 00 00 00')
        ->and($fresh->street)->toBe('Bosrandstraat')
        ->and($fresh->house_number)->toBe('10')
        ->and($fresh->postal_code)->toBe('8000')
        ->and($fresh->city)->toBe('Brugge')
        ->and($fresh->country_code)->toBe('BE');
});

it('behoudt het organisatielogo bij het opslaan van bedrijfsgegevens', function () {
    Storage::fake('public');
    [$tenant, $admin] = tenantWithAdmin();

    $logoPath = UploadedFile::fake()->image('logo.png')->store("tenant-logos/{$tenant->id}", 'public');
    $tenant->update(['logo_path' => $logoPath]);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('orgName', 'Acme Holding')
        ->set('orgEmail', 'info@acme.test')
        ->call('saveOrganisation')
        ->assertHasNoErrors();

    $fresh = $tenant->fresh();
    expect($fresh->logo_path)->toBe($logoPath)
        ->and($fresh->name)->toBe('Acme Holding')
        ->and($fresh->email)->toBe('info@acme.test');
});

it('behoudt bedrijfsgegevens bij het opslaan van het organisatielogo', function () {
    Storage::fake('public');
    [$tenant, $admin] = tenantWithAdmin();

    $tenant->update([
        'email' => 'info@acme.test',
        'phone' => '+32 50 00 00 00',
        'street' => 'Bosrandstraat',
        'house_number' => '10',
        'postal_code' => '8000',
        'city' => 'Brugge',
        'country_code' => 'BE',
    ]);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('orgLogo', UploadedFile::fake()->image('nieuw-logo.png'))
        ->assertHasNoErrors();

    $fresh = $tenant->fresh();
    expect($fresh->logo_path)->not->toBeNull()
        ->and($fresh->email)->toBe('info@acme.test')
        ->and($fresh->phone)->toBe('+32 50 00 00 00')
        ->and($fresh->street)->toBe('Bosrandstraat')
        ->and($fresh->city)->toBe('Brugge');
});

it('schakelt custom theme in bij het opslaan van portaalkleuren', function () {
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $tenant->update([
        'custom_theme_active' => false,
        'custom_theme_bg' => '#e7e8ec',
        'custom_theme_btn' => '#059669',
    ]);

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('customThemeBg', '#112233')
        ->set('customThemeBtn', '#445566')
        ->call('saveOrganisationInline')
        ->assertHasNoErrors();

    $fresh = $tenant->fresh();
    expect($fresh->custom_theme_active)->toBeTrue()
        ->and($fresh->custom_theme_bg)->toBe('#112233')
        ->and($fresh->custom_theme_btn)->toBe('#445566');
});

it('behoudt portaalkleuren bij het opslaan van organisatiegegevens via modal', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $tenant->update([
        'custom_theme_active' => true,
        'custom_theme_bg' => '#aabbcc',
        'custom_theme_btn' => '#ddeeff',
    ]);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('orgName', 'Acme Updated')
        ->call('saveOrganisation')
        ->assertHasNoErrors();

    $fresh = $tenant->fresh();
    expect($fresh->name)->toBe('Acme Updated')
        ->and($fresh->custom_theme_active)->toBeTrue()
        ->and($fresh->custom_theme_bg)->toBe('#aabbcc')
        ->and($fresh->custom_theme_btn)->toBe('#ddeeff');
});

it('laat een medewerker een portaal-achtergrond uploaden', function () {
    Storage::fake('public');
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('portalBackground', UploadedFile::fake()->image('portal-bg.jpg'))
        ->assertHasNoErrors();

    expect($tenant->fresh()->portal_background_path)->not->toBeNull();
});

it('laat een medewerker een portaal-achtergrond verwijderen', function () {
    Storage::fake('public');
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('portalBackground', UploadedFile::fake()->image('portal-bg.jpg'))
        ->assertHasNoErrors()
        ->call('removeOrganisationPortalBackground')
        ->assertHasNoErrors();

    expect($tenant->fresh()->portal_background_path)->toBeNull();
});

it('laat een medewerker een standaard portaal-achtergrond kiezen', function () {
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $presetKey = QrPrintablePageStockBackgroundCatalog::defaultPresetKey();

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('portalBackgroundStockPreset', $presetKey)
        ->assertHasNoErrors();

    $fresh = $tenant->fresh();
    expect($fresh->portal_background_path)->toBe($presetKey)
        ->and($fresh->portalBackgroundPublicUrl())->toBe(
            QrPrintablePageStockBackgroundCatalog::findByPresetKey($presetKey)['publicUrl'],
        );
});

it('vervangt een standaard portaal-achtergrond door een eigen upload', function () {
    Storage::fake('public');
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $presetKey = QrPrintablePageStockBackgroundCatalog::defaultPresetKey();

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('portalBackgroundStockPreset', $presetKey)
        ->set('portalBackground', UploadedFile::fake()->image('portal-bg.jpg'))
        ->assertHasNoErrors();

    $path = $tenant->fresh()->portal_background_path;
    expect($path)->not->toBeNull()
        ->and(TenantPortalBackground::isStockPath($path))->toBeFalse();
});

it('staat avif toe als livewire preview-mime voor portaal-achtergrond', function () {
    expect(config('livewire.temporary_file_upload.preview_mimes'))->toContain('avif');
});

it('laat een medewerker instellingen zien maar niet bedrijfsgegevens bewerken', function () {
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($employee)
        ->get(route('settings.index'))
        ->assertOk()
        ->assertSee(__('settings.org.readonly_hint'), false);

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('orgName', 'Hacked')
        ->call('saveOrganisation')
        ->assertForbidden();

    expect($tenant->fresh()->name)->not->toBe('Hacked');
});

it('laat een medewerker de WinProx-stijl aanpassen', function () {
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('uiTheme', 'dark')
        ->assertHasNoErrors();

    expect($employee->fresh()->ui_theme)->toBe('dark');
});

it('laat een medewerker branding-instellingen zien en aanpassen maar niet privacy-export', function () {
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($employee)
        ->get(route('settings.index'))
        ->assertOk()
        ->assertSee(__('settings.org.details_label'), false)
        ->assertSee(__('settings.org.logo_label'), false)
        ->assertSee(__('settings.style.title'), false)
        ->assertSee(__('settings.org.background_label'), false)
        ->assertSee(__('settings.org.portal_background_label'), false)
        ->assertSee(__('settings.org.shell_background_label'), false)
        ->assertSee(__('settings.org.portal_colors_label'), false)
        ->assertSee(__('settings.qr_stickers.title'), false)
        ->assertDontSee(__('settings.privacy.title'), false);

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('qrBrandingHeaderText', 'Scan voor meldingen')
        ->call('saveQrBrandingSettings')
        ->assertHasNoErrors();

    expect($tenant->fresh()->qrStickerSheetSetting(\App\Support\Qr\QrStickerSheetTemplate::Avery62x89R)?->header_text)
        ->toBe('Scan voor meldingen');

    expect($tenant->fresh()->qrStickerSheetSetting(\App\Support\Qr\QrStickerSheetTemplate::printablePageSettings())?->header_text)
        ->toBe('Scan voor meldingen');

    $this->actingAs($employee)
        ->get(route('account.data-export'))
        ->assertForbidden();
});

// --- Login-afdwinging ------------------------------------------------------

it('weigert login voor een gedeactiveerde gebruiker', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $user = User::factory()->inactive()->create([
        'tenant_id' => $tenant->id,
        'password' => Hash::make('geheim123'),
    ]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'geheim123')
        ->call('login')
        ->assertHasErrors('email');

    expect(auth()->check())->toBeFalse();
});

it('laat login toe voor een actieve gebruiker', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'password' => Hash::make('geheim123'),
    ]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'geheim123')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard'));

    expect(auth()->check())->toBeTrue();
});

// --- Teams: RBAC -----------------------------------------------------------

it('staat teambeheer-rollen correct toe (admin alles, medewerker enkel inhoud)', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);

    expect(Gate::forUser($admin)->allows('create', InternalTeam::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('deactivate', $team))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('delete', $team))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $team))->toBeTrue()
        ->and(Gate::forUser($employee)->allows('create', InternalTeam::class))->toBeFalse()
        ->and(Gate::forUser($employee)->allows('deactivate', $team))->toBeFalse()
        ->and(Gate::forUser($employee)->allows('delete', $team))->toBeFalse()
        ->and(Gate::forUser($employee)->allows('update', $team))->toBeTrue();
});

it('zet geen teamvertaling klaar zolang de organisatie die uit heeft', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $tenant->update(['translations_enabled' => false]);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->assertSee(__('settings.org.translations_label'))
        ->assertSet('translationsEnabled', false)
        ->set('translationsEnabled', true);

    expect($tenant->fresh()->translationsEnabled())->toBeTrue();

    $tenant->refresh()->update(['translations_enabled' => false]);

    expect($tenant->fresh()->translationsEnabled())->toBeFalse();

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openCreateTeam')
        ->set('teamName', 'Creche')
        ->call('saveTeam')
        ->assertHasNoErrors();

    $team = InternalTeam::where('name', 'Creche')->first();
    expect($team)->not->toBeNull()
        ->and(InternalTeamTranslation::query()->where('internal_team_id', $team->id)->count())->toBe(0);

    $tenant->update(['translations_enabled' => true]);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openCreateTeam')
        ->set('teamName', 'Hotel')
        ->call('saveTeam')
        ->assertHasNoErrors();

    $translated = InternalTeam::where('name', 'Hotel')->first();
    expect($translated)->not->toBeNull()
        ->and(InternalTeamTranslation::query()->where('internal_team_id', $translated->id)->count())->toBeGreaterThan(0);
});

it('laat een admin een team aanmaken en deactiveren', function () {
    [$tenant, $admin] = tenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openCreateTeam')
        ->set('teamName', 'Technische dienst')
        ->set('teamSortOrder', 3)
        ->call('saveTeam')
        ->assertHasNoErrors();

    $team = InternalTeam::where('name', 'Technische dienst')->first();
    expect($team)->not->toBeNull()
        ->and($team->sort_order)->toBe(3);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('setTeamActive', $team->id, false);

    expect($team->fresh()->is_active)->toBeFalse();
});

it('laat een admin een leeg team verwijderen', function () {
    [, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => Tenancy::id(), 'name' => 'Per ongeluk']);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->assertSee(__('common.button.delete'))
        ->call('deleteTeam', $team->id)
        ->assertHasNoErrors();

    expect(InternalTeam::find($team->id))->toBeNull();
});

it('toont geen verwijderknop voor een team met uitvoerders', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id]);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->assertDontSeeHtml('wire:click="deleteTeam('.$team->id.')"');
});

it('laat een medewerker teaminhoud bewerken maar niet aanmaken/deactiveren', function () {
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Schoonmaak']);

    Livewire::actingAs($employee)
        ->test(Team::class)
        ->call('openEditTeam', $team->id)
        ->set('teamName', 'Schoonmaak Plus')
        ->call('saveTeam')
        ->assertHasNoErrors();

    expect($team->fresh()->name)->toBe('Schoonmaak Plus');

    Livewire::actingAs($employee)
        ->test(Team::class)
        ->call('openCreateTeam')
        ->assertForbidden();

    Livewire::actingAs($employee)
        ->test(Team::class)
        ->call('setTeamActive', $team->id, false)
        ->assertForbidden();

    Livewire::actingAs($employee)
        ->test(Team::class)
        ->call('deleteTeam', $team->id)
        ->assertForbidden();

    expect($team->fresh()->is_active)->toBeTrue();
});

it('laat een admin een teamvertaling opslaan vanuit bewerken', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Technische ploeg',
        'original_language' => 'nl',
        'is_active' => true,
    ]);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openEditTeam', $team->id)
        ->set('teamPreviewLocale', 'en')
        ->set('teamTranslationName', 'Technical team')
        ->call('saveTeamTranslationOverride')
        ->assertHasNoErrors();

    $translation = InternalTeamTranslation::query()
        ->where('internal_team_id', $team->id)
        ->where('locale', 'en')
        ->first();

    expect($translation)->not->toBeNull()
        ->and($translation?->name)->toBe('Technical team');
});

// --- Workers ---------------------------------------------------------------

it('laat een team-beheerder een worker toevoegen', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openAddWorker', $team->id)
        ->set('workerFirstName', 'Sven')
        ->set('workerLastName', 'Peeters')
        ->call('saveWorker')
        ->assertHasNoErrors();

    $worker = Worker::where('first_name', 'Sven')->first();
    expect($worker)->not->toBeNull()
        ->and($worker->internal_team_id)->toBe($team->id)
        ->and($worker->is_teamleader)->toBeFalse();
});

it('laat via create_worker een team kiezen bij het aanmaken van een uitvoerder', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $teamA = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ploeg A', 'sort_order' => 1]);
    $teamB = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ploeg B', 'sort_order' => 2]);

    Livewire::actingAs($admin)
        ->withQueryParams(['section' => 'teams', 'create_worker' => 1])
        ->test(Team::class)
        ->assertSet('showWorkerModal', true)
        ->assertSet('addingWorkerTeamId', $teamA->id)
        ->assertSee(__('team.workers.modal.team'), false)
        ->set('addingWorkerTeamId', $teamB->id)
        ->set('workerFirstName', 'Lara')
        ->set('workerLastName', 'Janssens')
        ->call('saveWorker')
        ->assertHasNoErrors();

    $worker = Worker::where('first_name', 'Lara')->first();
    expect($worker)->not->toBeNull()
        ->and($worker->internal_team_id)->toBe($teamB->id);
});

it('verplaatst een worker naar een ander team via de bewerk-modal', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $teamA = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ploeg A']);
    $teamB = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ploeg B']);
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $teamA->id]);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openEditWorker', $worker->id)
        ->assertSet('addingWorkerTeamId', $teamA->id)
        ->assertSee(__('team.workers.modal.team'), false)
        ->assertSeeHtml('value="'.$teamB->id.'"')
        ->set('addingWorkerTeamId', $teamB->id)
        ->call('saveWorker')
        ->assertHasNoErrors();

    expect($worker->fresh()->internal_team_id)->toBe($teamB->id);
});

it('wijst een team van een andere tenant af bij team-wissel van een worker', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $ownTeam = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $foreignTeam = InternalTeam::factory()->create();
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $ownTeam->id]);

    // Tenant-scope maakt het vreemde team onvindbaar → selectie valt weg → validatiefout.
    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openEditWorker', $worker->id)
        ->set('addingWorkerTeamId', $foreignTeam->id)
        ->assertSet('addingWorkerTeamId', null)
        ->call('saveWorker')
        ->assertHasErrors(['addingWorkerTeamId']);

    expect($worker->fresh()->internal_team_id)->toBe($ownTeam->id);
});

it('wisselt de teamleader-vlag van een worker', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id]);

    Livewire::actingAs($admin)->test(Team::class)->call('setWorkerTeamleader', $worker->id, true);
    expect($worker->fresh()->is_teamleader)->toBeTrue();

    Livewire::actingAs($admin)->test(Team::class)->call('setWorkerTeamleader', $worker->id, false);
    expect($worker->fresh()->is_teamleader)->toBeFalse();
});

it('ontgrendelt in icoonmodus: wist slug, pogingen, lockout en devices', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->withIcon('star')->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_failed_attempts' => 2,
        'field_icon_locked_at' => now(),
    ]);
    WorkerDevice::factory()->create(['tenant_id' => $tenant->id, 'worker_id' => $worker->id]);

    expect($worker->devices()->count())->toBe(1);

    Livewire::actingAs($admin)->test(Team::class)->call('unlockWorker', $worker->id);

    $fresh = $worker->fresh();
    expect($fresh->field_icon_slug)->toBeNull()
        ->and($fresh->field_icon_failed_attempts)->toBe(0)
        ->and($fresh->field_icon_locked_at)->toBeNull()
        ->and($fresh->devices()->count())->toBe(0);
});

it('wisselt de actief-vlag van een worker en verwijdert een worker', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id]);

    Livewire::actingAs($admin)->test(Team::class)->call('setWorkerActive', $worker->id, false);
    expect($worker->fresh()->is_active)->toBeFalse();

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openEditWorker', $worker->id)
        ->assertSet('showWorkerModal', true)
        ->call('deleteWorker', $worker->id)
        ->assertSet('showWorkerModal', false)
        ->assertSet('editingWorkerId', null);

    expect(Worker::find($worker->id))->toBeNull();
});

it('houdt zeldzame worker-acties in de bewerk-modal, niet in de lijst', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);

    $page = Livewire::actingAs($admin)->test(Team::class, ['internalTeam' => $team]);

    $page
        ->assertSeeHtml('wire:click="openEditWorker('.$worker->id.')"')
        ->assertDontSeeHtml('wire:click="unlockWorker('.$worker->id.')"')
        ->assertDontSeeHtml('wire:click="setWorkerTeamleader('.$worker->id)
        ->assertDontSeeHtml('wire:click="deleteWorker('.$worker->id.')"')
        ->assertDontSeeHtml('wire:click="setWorkerActive('.$worker->id)
        ->assertDontSeeHtml('wire:click="clearWorkerClockDevice('.$worker->id.')"')
        ->assertDontSeeHtml('wire:click="clearWorkerClockPin('.$worker->id.')"');

    $page
        ->call('openAddWorker', $team->id)
        ->assertDontSeeHtml('wire:click="unlockWorker(')
        ->call('cancelWorkerModal');

    $page
        ->call('openEditWorker', $worker->id)
        ->assertSee(__('team.workers.modal.role_title'), false)
        ->assertSee(__('team.workers.modal.clock_title'), false)
        ->assertSee(__('team.workers.modal.status_title'), false)
        ->assertSeeHtml('wire:click="unlockWorker('.$worker->id.')"')
        ->assertSeeHtml('wire:click="setWorkerTeamleader('.$worker->id.', true)"')
        ->assertSeeHtml('wire:click="deleteWorker('.$worker->id.')"')
        ->assertSeeHtml('wire:click="setWorkerActive('.$worker->id.', false)"');
});

it('verbergt icoonstatus en icoonreset wanneer de pincode verplicht is', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->claimable()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);

    $pill = '<span class="wp-pill wp-pill--progress">'.e(__('team.workers.no_icon')).'</span>';

    // Nog geen icoon en niet geblokkeerd: niets te ontgrendelen.
    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openEditWorker', $worker->id)
        ->assertDontSeeHtml('wire:click="unlockWorker('.$worker->id.')"');

    Livewire::actingAs($admin)
        ->test(Team::class, ['internalTeam' => $team])
        ->assertSeeHtml($pill);

    $tenant->forceFill([
        'has_time_module' => true,
        'time_require_worker_pin' => true,
    ])->save();

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openEditWorker', $worker->id)
        ->assertDontSeeHtml('wire:click="unlockWorker('.$worker->id.')"')
        ->assertDontSee(__('team.workers.modal.clock_hint_pin'), false);

    Livewire::actingAs($admin)
        ->test(Team::class, ['internalTeam' => $team])
        ->assertDontSeeHtml($pill);

    $device = WorkerDevice::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
    ]);
    $worker->forceFill(['clock_device_id' => $device->id])->save();

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openEditWorker', $worker->id)
        ->assertDontSeeHtml('wire:click="unlockWorker('.$worker->id.')"')
        ->assertSeeHtml('wire:click="clearWorkerClockDevice('.$worker->id.')"')
        ->assertSee(__('team.workers.modal.clock_hint_pin'), false);
});

it('ververst de teamlijst direct na terugdraaien van een worker CSV-import', function () {
    [$tenant, $admin] = tenantWithAdmin();

    $csvPath = tempnam(sys_get_temp_dir(), 'workers_team_test_') . '.csv';
    $handle = fopen($csvPath, 'w');
    fputcsv($handle, ['team_name', 'first_name', 'last_name']);
    fputcsv($handle, ['Import Team', 'Jan', 'Janssen']);
    fputcsv($handle, ['Import Team', 'Piet', 'Pieters']);
    fclose($handle);

    $importDto = new \App\Data\Workers\ImportWorkersData(filePath: $csvPath, originalName: 'workers.csv');
    $importResult = app(\App\Actions\Workers\ImportWorkersAction::class)->handle($importDto, $tenant->id, $admin->id);

    expect($importResult['success'])->toBeTrue();

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->assertSee('Import Team')
        ->call('deleteWorkerImportBatch', $importResult['batch_id'])
        ->assertDontSee('Import Team')
        ->assertSet('workersImportNoticeType', 'success');

    expect(InternalTeam::where('tenant_id', $tenant->id)->where('name', 'Import Team')->exists())->toBeFalse();

    unlink($csvPath);
});

// --- Tenant-isolatie -------------------------------------------------------

it('toont geen teams of gebruikers van een andere tenant', function () {
    $tenantB = Tenant::factory()->create(['name' => 'Andere BV']);
    Tenancy::actAs($tenantB->id);
    InternalTeam::factory()->create(['tenant_id' => $tenantB->id, 'name' => 'Geheim Team B']);
    User::factory()->employee()->create(['tenant_id' => $tenantB->id, 'name' => 'Bob van B', 'email' => 'bob@b.test']);

    [$tenantA, $adminA] = tenantWithAdmin();
    InternalTeam::factory()->create(['tenant_id' => $tenantA->id, 'name' => 'Team A']);

    Livewire::actingAs($adminA)
        ->test(Team::class)
        ->assertSee('Team A')
        ->assertDontSee('Geheim Team B')
        ->assertDontSee('bob@b.test');
});

it('laat een medewerker een backoffice-achtergrond kiezen, uploaden en verwijderen', function () {
    Storage::fake('public');
    [$tenant] = tenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $presetKey = QrPrintablePageStockBackgroundCatalog::defaultPresetKey();

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('shellBackgroundStockPreset', $presetKey)
        ->assertHasNoErrors();

    expect($tenant->fresh()->shell_background_path)->toBe($presetKey)
        ->and($tenant->fresh()->shellBackgroundPublicUrl())->toBe(
            QrPrintablePageStockBackgroundCatalog::findByPresetKey($presetKey)['publicUrl'],
        );

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('shellBackground', UploadedFile::fake()->image('shell-bg.jpg'))
        ->assertHasNoErrors();

    $path = $tenant->fresh()->shell_background_path;
    expect($path)->not->toBeNull()
        ->and(TenantPortalBackground::isStockPath($path))->toBeFalse();

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->call('removeOrganisationShellBackground')
        ->assertHasNoErrors();

    expect($tenant->fresh()->shell_background_path)->toBeNull();

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('shellBackgroundStockPreset', 'images/svg/background1.svg')
        ->assertHasNoErrors();

    expect($tenant->fresh()->shell_background_path)->toBe('images/svg/background1.svg')
        ->and($tenant->fresh()->shellBackgroundPublicUrl())->toBe(asset('images/svg/background1.svg'));
});
