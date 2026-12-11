<?php

use App\Actions\Dashboard\BuildDashboardIntentHubAction;
use App\Enums\IssueSource;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Enums\TaskStatus;
use App\Livewire\Dashboard;
use App\Models\Category;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Issue;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

it('toont het dashboard met tenant-gescopete KPI-tellingen', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->count(3)->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    Issue::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => TaskStatus::New,
        'approved_at' => now(),
        'description' => 'Recente zichtbare melding',
    ]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.kpi.new_issues'))
        ->assertSee(__('dashboard.kpi.open_tasks'))
        ->assertSee(__('dashboard.recent.title'))
        ->assertSee('Recente zichtbare melding');
});

it('toont na registratie een succesblok met assistant task video op dashboard', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->withSession(['register_success' => true])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('video/assistant_task_160.mp4', false)
        ->assertSee(__('dashboard.register_success.title'));
});

it('toont geen zwevend WinProx-logo in de desktop-app', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('wp-brand-float', false)
        ->assertSee('wp-sidebar-header-logo', false)
        ->assertSee('data-wp-pwa-nav', false)
        ->assertSee('wp-nav-link--home', false)
        ->assertSee(__('common.nav.back'), false)
        ->assertSee(__('common.nav.reload'), false);
});

it('toont meldingen van een andere tenant niet op het dashboard', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenantA->id]);

    Issue::factory()->create([
        'tenant_id' => $tenantB->id,
        'approved_at' => now(),
        'description' => 'Melding van een andere tenant',
    ]);

    Tenancy::actAs($tenantA->id);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertDontSee('Melding van een andere tenant');
});

it('zet wacht-op-controle meldingen bovenaan en daarna de nieuwste', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $makeApproved = function (string $description, CarbonInterface $createdAt) use ($tenant) {
        return Issue::factory()->create([
            'tenant_id' => $tenant->id,
            'status' => TaskStatus::New,
            'approved_at' => now(),
            'description' => $description,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    };

    $makeApproved('Oudere goedgekeurd', now()->subDays(3));
    $makeApproved('Nieuwere goedgekeurd', now()->subDay());

    Issue::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => TaskStatus::New,
        'approved_at' => null,
        'description' => 'Oudere wacht op controle',
        'created_at' => now()->subHours(5),
        'updated_at' => now()->subHours(5),
    ]);
    Issue::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => TaskStatus::New,
        'approved_at' => null,
        'description' => 'Recente wacht op controle',
        'created_at' => now()->subHour(),
        'updated_at' => now()->subHour(),
    ]);

    Issue::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => TaskStatus::Closed,
        'approved_at' => now(),
        'description' => 'Gesloten verborgen',
    ]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertDontSee('Gesloten verborgen')
        ->assertSeeInOrder([
            'Recente wacht op controle',
            'Oudere wacht op controle',
            'Nieuwere goedgekeurd',
            'Oudere goedgekeurd',
        ]);
});

it('toont de proefperiode-batterijcapsule op het dashboard', function () {
    config(['billing.trial_days' => 30]);

    $tenant = Tenant::factory()->create([
        'trial_ends_at' => now()->addDays(18),
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.trial_capsule.trial_short', ['days' => 18]))
        ->assertSee('images/battery3.png', false);
});

it('toont de abonnements-batterijcapsule na planactivatie', function () {
    $tenant = Tenant::factory()->create([
        'trial_ends_at' => now(),
        'billing_plan' => 'winprox_10',
        'billing_active_until' => now()->addDays(29),
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.trial_capsule.paid_short', ['days' => 29]))
        ->assertSee('images/battery1.png', false);
});

it('vult de abonnementsbatterij alleen over de laatste 30 dagen', function () {
    $far = Tenant::factory()->create([
        'trial_ends_at' => now(),
        'billing_plan' => 'winprox_10',
        'billing_active_until' => now()->addDays(200),
    ]);
    $near = Tenant::factory()->create([
        'trial_ends_at' => now(),
        'billing_plan' => 'winprox_10',
        'billing_active_until' => now()->addDays(10),
    ]);

    expect($far->paidSubscriptionBatteryState()['blocks_remaining'])->toBe(5)
        ->and($far->portalDashboardBatteryState()['days_remaining'])->toBe(200)
        ->and($near->paidSubscriptionBatteryState()['blocks_remaining'])->toBe(2);
});

it('toont conditionele actie-KPIâ€™s alleen bij telling groter dan nul', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'has_iot_module' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.kpi.present_now'))
        ->assertDontSee(__('dashboard.kpi.pending_review'))
        ->assertDontSeeHtml('wp-kpi--pending_absence')
        ->assertDontSeeHtml('wp-kpi--iot_alarms');

    Issue::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => TaskStatus::New,
        'approved_at' => null,
        'description' => 'Wacht op QR-controle',
    ]);

    Issue::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => TaskStatus::New,
        'approved_at' => now(),
        'source' => IssueSource::Iot,
        'description' => 'Open IoT-alarm',
    ]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.kpi.pending_review'))
        ->assertSee(__('dashboard.kpi.iot_alarms'))
        ->assertSeeHtml('wp-kpi--pending_review')
        ->assertSeeHtml('wp-kpi--iot_alarms');
});

it('verbergt IoT-KPI zonder IoT-module ook bij open IoT-meldingen', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'has_iot_module' => false,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    Issue::factory()->create([
        'tenant_id' => $tenant->id,
        'status' => TaskStatus::New,
        'approved_at' => now(),
        'source' => IssueSource::Iot,
        'description' => 'Verborgen IoT zonder module',
    ]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertDontSeeHtml('wp-kpi--iot_alarms');
});

it('toont de intent-hub boven de KPI’s met begroeting en snelkoppelingen', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'work_menu_inspection_rounds_enabled' => true,
    ]);
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Anna Peeters',
    ]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    Issue::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'status' => TaskStatus::New,
        'approved_at' => now(),
    ]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.intent.title'))
        ->assertSee('Anna')
        ->assertSee(__('dashboard.intent.tiles.day_task_favorites.body'))
        ->assertSee(__('dashboard.intent.tiles.day_task.title'))
        ->assertSee(__('dashboard.intent.tiles.location.title'))
        ->assertSee(__('dashboard.intent.tiles.worker.title'))
        ->assertSee(__('dashboard.intent.tiles.presence.title'))
        ->assertSee(__('dashboard.intent.tiles.manual_clock_in.title'))
        ->assertSee(__('dashboard.intent.tiles.manual_clock_in.body'))
        ->assertSee(__('dashboard.intent.tiles.today_tasks.title'))
        ->assertSee(__('dashboard.intent.tiles.roster.title'))
        ->assertSee(__('dashboard.intent.tiles.workers.title'))
        ->assertSeeInOrder([
            __('dashboard.intent.tiles.worker.title'),
            __('dashboard.intent.tiles.presence.title'),
            __('dashboard.intent.tiles.today_tasks.title'),
            __('dashboard.intent.tiles.roster.title'),
            __('dashboard.intent.tiles.workers.title'),
        ])
        ->assertSeeHtml('wp-kpi--favorite')
        ->assertSeeHtml('wp-dashboard-intent')
        ->assertSee(__('dashboard.kpi.new_issues'))
        ->call('openManualClockIn')
        ->assertSet('showManualClockInModal', true)
        ->assertSee(__('time.manual_clock_in.subtitle'));
});

it('onthoudt de volgorde van de snelkoppelingen per gebruiker', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'work_menu_inspection_rounds_enabled' => true,
    ]);
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Anna Peeters',
    ]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSeeHtml('wp-kpi--arrange-hint')
        ->assertSeeHtml('data-wp-intent-tile="arrange_hint"')
        ->assertSee(__('dashboard.intent.tiles.arrange_hint.title'))
        ->assertSee(__('dashboard.intent.tiles.arrange_hint.body'))
        ->assertSeeHtml('data-wp-intent-tile="roster"')
        ->call('reorderIntentTiles', ['roster', 'nope', 'worker', 'roster'])
        ->assertDontSee(__('dashboard.intent.tiles.arrange_hint.title'))
        ->assertSeeInOrder([
            __('dashboard.intent.tiles.roster.title'),
            __('dashboard.intent.tiles.worker.title'),
            __('dashboard.intent.tiles.day_task_favorites.title'),
        ]);

    expect($user->refresh()->dashboard_intent_order)->toBe(['roster', 'worker']);

    $ordered = Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->call('reorderIntentTiles', ['worker', 'hidden_box', 'roster']);

    $html = $ordered->html();
    $rosterAt = strpos($html, 'data-wp-intent-tile="roster"');
    $boxAt = strpos($html, 'data-wp-intent-tile="hidden_box"');

    expect($rosterAt)->not->toBeFalse()
        ->and($boxAt)->toBeGreaterThan($rosterAt)
        ->and($user->refresh()->dashboard_intent_order)->toBe(['worker', 'roster', 'hidden_box']);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSeeInOrder([
            __('dashboard.intent.tiles.worker.title'),
            __('dashboard.intent.tiles.roster.title'),
        ]);
});

it('zet een kader weg in de container en zet het terug', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'work_menu_inspection_rounds_enabled' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $other = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.intent.hidden_box.empty'))
        ->assertSeeHtml('data-wp-intent-bin')
        ->assertSeeHtml('data-wp-intent-hideable="1"')
        ->assertSeeHtml('data-wp-intent-tile="location"')
        ->call('hideIntentTile', 'hidden_box')
        ->call('hideIntentTile', 'arrange_hint')
        ->call('hideIntentTile', 'nope')
        ->assertSeeHtml('data-wp-intent-tile="location"')
        ->call('hideIntentTile', 'location')
        ->assertDontSeeHtml('data-wp-intent-tile="location"')
        ->assertSee(__('dashboard.intent.hidden_box.one'))
        ->call('openHiddenTiles')
        ->assertSet('showHiddenTiles', true)
        ->assertSeeHtml('data-wp-intent-hidden="1"')
        ->assertSee(__('dashboard.intent.tiles.location.title'))
        ->call('restoreIntentTile', 'location', ['worker', 'location', 'hidden_box'])
        ->assertSet('showHiddenTiles', false)
        ->assertSeeHtml('data-wp-intent-tile="location"')
        ->assertSee(__('dashboard.intent.hidden_box.empty'));

    expect($user->refresh()->dashboard_hidden_tiles)->toBe([])
        ->and($user->dashboard_intent_order)->toBe(['worker', 'location', 'hidden_box']);

    Livewire::actingAs($other)
        ->test(Dashboard::class)
        ->assertSeeHtml('data-wp-intent-tile="location"')
        ->assertSee(__('dashboard.intent.hidden_box.empty'));
});

it('zet een telling weg in de dashboardcontainer en niet in de snelkoppelingen', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'work_menu_inspection_rounds_enabled' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $other = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $dashboard = Livewire::actingAs($user)->test(Dashboard::class);
    $html = $dashboard->html();
    expect(substr_count($html, 'x-data="wpIntentTiles"'))->toBe(1)
        ->and(substr_count($html, 'data-wp-intent-root'))->toBe(2)
        ->and($html)->toContain('data-wp-hide-method="hideDashboardKpi"')
        ->and($html)->not->toContain('data-wp-hide-method="hideIntentTile"');

    $dashboard
        ->assertSeeHtml('data-wp-tile-mode="hide"')
        ->assertSeeInOrder([
            'data-wp-intent-tile="new_issues"',
            'data-wp-intent-tile="hidden_kpi_box"',
        ], false)
        ->assertSeeHtml('data-wp-intent-tile="new_issues"')
        ->assertSeeHtml('data-wp-intent-tile="location"')
        ->call('hideDashboardKpi', 'location')
        ->call('hideDashboardKpi', 'hidden_box')
        ->assertSeeHtml('data-wp-intent-tile="new_issues"')
        ->assertSeeHtml('data-wp-intent-tile="location"')
        ->call('hideDashboardKpi', 'new_issues')
        ->assertDontSeeHtml('data-wp-intent-tile="new_issues"')
        ->assertSeeHtml('data-wp-intent-tile="location"')
        ->call('openHiddenKpis')
        ->assertSet('showHiddenKpis', true)
        ->assertSeeHtml('data-wp-intent-hidden="1"')
        ->call('restoreDashboardKpi', 'new_issues')
        ->assertSet('showHiddenKpis', false)
        ->assertSeeHtml('data-wp-intent-tile="new_issues"');

    expect($user->refresh()->dashboard_hidden_kpis)->toBe([])
        ->and($user->dashboard_hidden_tiles)->toBeNull();

    Livewire::actingAs($other)
        ->test(Dashboard::class)
        ->assertSeeHtml('data-wp-intent-tile="new_issues"');
});

it('verbergt Time-tegels in de intent-hub zonder Time-module', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => false,
        'work_menu_inspection_rounds_enabled' => true,
        'trial_ends_at' => null,
    ]);
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
    ]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    // Voorkom dat trial-entitlements Time alsnog aanzetten tijdens render.
    $tenant->forceFill(['has_time_module' => false])->save();

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.intent.title'))
        ->assertDontSee(__('dashboard.intent.tiles.roster.title'))
        ->assertDontSee(__('dashboard.intent.tiles.presence.title'))
        ->assertDontSee(__('dashboard.intent.tiles.manual_clock_in.title'))
        ->assertSee(__('dashboard.intent.tiles.day_task_favorites.body'))
        ->assertSee(__('dashboard.intent.tiles.today_tasks.title'))
        ->assertSee(__('dashboard.intent.tiles.day_task.title'));
});

it('verbergt Welke taken vandaag zonder kalender in het werkmenu', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => false,
        'work_menu_calendar_enabled' => false,
        'work_menu_inspection_rounds_enabled' => true,
        'trial_ends_at' => null,
    ]);
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
    ]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $tenant->forceFill([
        'has_time_module' => false,
        'work_menu_calendar_enabled' => false,
    ])->save();

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertDontSee(__('dashboard.intent.tiles.today_tasks.title'))
        ->assertSee(__('dashboard.intent.tiles.day_task.title'));
});

it('toont bezettingstekort-KPI met link naar het uurrooster', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    Tenancy::actAs($tenant->id);

    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $type = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'D',
        'kind' => ShiftTypeKind::Work,
        'is_active' => true,
    ]);
    $location->update(['min_staffing' => [(string) $type->id => 1]]);

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.kpi.staffing_shortfalls'))
        ->assertSeeHtml('wp-kpi--staffing_shortfalls')
        ->assertSee(route('time.schedule.index'));

    for ($i = 0; $i < 7; $i++) {
        $date = now()->startOfWeek()->addDays($i);
        if ($date->isToday() || $date->isFuture()) {
            PlannedShift::factory()->create([
                'tenant_id' => $tenant->id,
                'worker_id' => $worker->id,
                'work_date' => $date->toDateString(),
                'shift_type_id' => $type->id,
                'kind' => ShiftTypeKind::Work,
                'location_id' => $location->id,
                'status' => PlannedShiftStatus::Draft,
            ]);
        }
    }

    Livewire::actingAs($user)
        ->test(Dashboard::class)
        ->assertDontSee(__('dashboard.kpi.staffing_shortfalls'));
});

it('gebruikt op elke startpagina-tegel een lijn-icoon en nooit een afbeelding', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'work_menu_inspection_rounds_enabled' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    Tenancy::actAs($tenant->id);
    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $hub = app(BuildDashboardIntentHubAction::class)->handle($tenant, $user);

    expect($hub->tiles)->not->toBeEmpty();
    foreach ($hub->tiles as $tile) {
        $html = Blade::render('<x-wp-icon :name="$name" />', ['name' => $tile['icon']]);
        expect($html)->toContain('<svg')
            ->and($html)->not->toContain('wp-icon--img');
    }
});
