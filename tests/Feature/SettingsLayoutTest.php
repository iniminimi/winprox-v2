<?php

declare(strict_types=1);

use App\Livewire\Pages\Settings;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

const SETTINGS_SECTION_IDS = [
    'settings-organisation',
    'settings-time',
    'settings-work',
    'settings-branding',
    'settings-integrations',
    'settings-account',
];

function settingsLayoutCheckmateTenant(): Tenant
{
    return Tenant::factory()->create([
        'checkmate_mode' => true,
        'customers_on_location' => true,
        'has_time_module' => false,
        'time_roster_enabled' => false,
        'time_gps_visits' => true,
        'time_gps_visit_radius_meters' => 100,
        'billing_plan' => 'checkmate',
        'billing_active_until' => now()->addMonth(),
    ]);
}

/** @return array<string, mixed> */
function settingsLayoutTenantSnapshot(Tenant $tenant): array
{
    return Tenant::query()->findOrFail($tenant->id)->getAttributes();
}

it('toont een beheerder alle zes rubrieken, met de bestaande ankers erin', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($admin)->get(route('settings.index'))->assertOk();

    foreach (SETTINGS_SECTION_IDS as $id) {
        $response->assertSee('id="'.$id.'"', false);
    }

    $response
        ->assertSee(__('settings.sections.organisation.title'))
        ->assertSee(__('settings.sections.account.title'))
        ->assertSee('id="settings-presence"', false)
        ->assertSee('id="settings-privacy"', false)
        ->assertSee('id="settings-work-menu"', false)
        ->assertSee('id="settings-messages"', false)
        ->assertSee('id="settings-roster"', false)
        ->assertSee('id="settings-passkeys"', false)
        ->assertSee('wire:model.live="employeesMayManageLocations"', false)
        ->assertSee('wire:model="timeTeamRoster"', false)
        ->assertSee('wire:model.live="photoAlbumEnabled"', false)
        ->assertSee('wire:model.live="notifyOnNewIssueEmail"', false)
        // API & webhooks blijft voorbehouden aan wie die pagina mag zien (zoals in het menu).
        ->assertDontSee('href="'.route('settings.api').'"', false);
});

it('toont een medewerker alleen organisatie (lezen), vormgeving en mijn account', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($employee)->get(route('settings.index'))->assertOk();

    $response
        ->assertSee('id="settings-organisation"', false)
        ->assertSee('id="settings-branding"', false)
        ->assertSee('id="settings-account"', false)
        ->assertDontSee('id="settings-time"', false)
        ->assertDontSee('id="settings-work"', false)
        ->assertDontSee('id="settings-integrations"', false)
        ->assertSee(__('settings.org.readonly_hint'))
        ->assertDontSee('openOrgModal', false)
        ->assertDontSee('wire:model.live="employeesMayManageLocations"', false)
        ->assertDontSee('wire:model.live="backofficePhoneLogin"', false)
        ->assertDontSee('saveTimeClockSecurity', false)
        ->assertDontSee('saveWorkMenuSettings', false)
        ->assertDontSee('id="settings-presence"', false)
        ->assertDontSee('id="settings-privacy"', false);
});

it('geeft een Checkmate-tenant geen verborgen schakelaars', function () {
    $tenant = settingsLayoutCheckmateTenant();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $response = $this->actingAs($admin)->get(route('settings.index'))->assertOk();

    $response
        ->assertSee('id="settings-organisation"', false)
        ->assertSee('id="settings-time"', false)
        ->assertSee('id="settings-work"', false)
        ->assertSee('id="settings-branding"', false)
        ->assertSee('id="settings-integrations"', false)
        ->assertSee('id="settings-account"', false)
        ->assertSee('id="settings-presence"', false)
        ->assertSee('wire:model="timeRequireWorkerPin"', false)
        ->assertSee('wire:model="timeGpsVisits"', false)
        ->assertSee('wire:model="customersOnLocation"', false);

    foreach ([
        'saveWorkMenuSettings',
        'saveMessagesSettings',
        'saveTimeRoster',
        'wire:model.live="photoAlbumEnabled"',
        'wire:model.live="cameraPhotosStaffEnabled"',
        'wire:model.live="employeesMayViewSense"',
        'wire:model.live="employeesMayManageScreens"',
        'wire:model.live="employeesMayCorrectShifts"',
        'wire:model.live="employeesMayCorrectRoster"',
        'wire:model="timeBackofficeClock"',
        'wire:model="timeAllowExternalWorkers"',
        'wire:model="timeWorkerLockoutRelease"',
        'wire:model="timeWorkerPasskeys"',
        'wire:model="timeEvacuationList"',
        'wire:model="timeGpsOnClock"',
        'wire:model="timeTeamRoster"',
        'wire:model="timeRosterEnabled"',
        'wire:model.live="notifyOnNewIssueEmail"',
        'saveQrBrandingSettings',
        'loadConfigOverview',
        'href="'.route('settings.api').'"',
    ] as $hidden) {
        $response->assertDontSee($hidden, false);
    }
});

it('opent de rubriek Integraties & gegevens vanuit ?open=presence en ?open=privacy', function (string $open) {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $html = $this->actingAs($admin)
        ->get(route('settings.index', ['open' => $open]))
        ->assertOk()
        ->getContent();

    expect($html)->toMatch('/id="settings-integrations"[^>]*x-data="\{ open: true \}"/')
        ->and($html)->toMatch('/id="settings-time"[^>]*x-data="\{ open: false \}"/');
})->with(['presence', 'privacy']);

it('verandert geen enkele tenantkolom door de pagina te tonen', function (string $who) {
    $tenant = $who === 'checkmate'
        ? settingsLayoutCheckmateTenant()
        : Tenant::factory()->create(['has_time_module' => true]);
    $user = $who === 'employee'
        ? User::factory()->employee()->create(['tenant_id' => $tenant->id])
        : User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $before = settingsLayoutTenantSnapshot($tenant);

    $this->actingAs($user)->get(route('settings.index'))->assertOk();
    $this->actingAs($user)->get(route('settings.index', ['open' => 'presence']))->assertOk();
    Livewire::actingAs($user)->test(Settings::class)->assertOk();

    expect(settingsLayoutTenantSnapshot($tenant))->toBe($before);
})->with(['admin', 'employee', 'checkmate']);

it('bewaart het teamrooster via de groep Uurrooster zonder andere prikklokinstellingen te wijzigen', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'time_team_roster' => true,
        'time_require_worker_pin' => true,
        'time_gps_visits' => true,
        'time_gps_visit_radius_meters' => 120,
        'time_evacuation_list' => true,
    ]);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $before = settingsLayoutTenantSnapshot($tenant);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('timeTeamRoster', false)
        ->call('saveTimeRoster')
        ->assertHasNoErrors();

    $after = settingsLayoutTenantSnapshot($tenant);

    expect((bool) $after['time_team_roster'])->toBeFalse()
        ->and((bool) $after['time_require_worker_pin'])->toBeTrue()
        ->and((bool) $after['time_gps_visits'])->toBeTrue()
        ->and((int) $after['time_gps_visit_radius_meters'])->toBe(120)
        ->and((bool) $after['time_evacuation_list'])->toBeTrue()
        ->and((bool) $after['time_roster_enabled'])->toBe((bool) $before['time_roster_enabled']);

    // En de knop van de prikklokgroepen laat het teamrooster staan.
    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->call('saveTimeClockSecurity')
        ->assertHasNoErrors();

    expect((bool) settingsLayoutTenantSnapshot($tenant)['time_team_roster'])->toBeFalse();
});
