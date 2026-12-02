<?php

use App\Actions\Billing\ActivateSubscriptionPlanAction;
use App\Actions\Billing\ApplyPlanEntitlementsAction;
use App\Actions\Billing\UpdateBillingSeatsQtyAction;
use App\Actions\Customers\CreateCustomerWithLocationAction;
use App\Actions\Customers\SuggestCustomerNameMatchesAction;
use App\Actions\Portal\ResolveWorkerIdentityForTenantAction;
use App\Actions\Time\ClockInAction;
use App\Actions\Time\EndWorkBreakAction;
use App\Actions\Time\StartWorkBreakAction;
use App\Actions\Time\CreateClockPointAction;
use App\Actions\Time\RequestPresenceComplianceAction;
use App\Actions\Time\SetClockPointActiveAction;
use App\Actions\Time\StartWorkVisitAction;
use App\Actions\Time\SuggestNearbyClockUnitsAction;
use App\Actions\Time\UpdateClockPointAction;
use App\Livewire\Time\ClockPointsIndex;
use App\Enums\PresenceComplianceScope;
use App\Enums\PresenceSourceEvent;
use App\Enums\WorkerIdentityStatus;
use App\Livewire\Customers\Index as CustomersIndex;
use App\Livewire\Dashboard;
use App\Livewire\Locations\Index as LocationsIndex;
use App\Livewire\Public\TimePortal;
use App\Livewire\Pages\Settings;
use App\Livewire\Pages\Subscription;
use App\Livewire\Pages\Team as TeamPage;
use App\Livewire\Platform\Tenants as PlatformTenants;
use App\Models\Category;
use App\Models\ClockPoint;
use App\Models\Customer;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\PresenceSubmission;
use App\Models\Tenant;
use App\Models\Unit;
use App\Support\Checkmate\CheckmateDefaultCategoryCatalog;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkShift;
use App\Models\WorkVisit;
use App\Support\Billing\BillingCatalogViewData;
use App\Support\Locations\GoogleMapsAddressLine;
use App\Support\Portal\WorkerDeviceSession;
use App\Support\Portal\WorkerVerification;
use App\Support\Tenancy;
use Livewire\Livewire;
use Illuminate\Support\Facades\Mail;

afterEach(fn () => Tenancy::forget());

function checkmateTenant(array $attrs = []): Tenant
{
    return Tenant::factory()->create(array_merge([
        'checkmate_mode' => true,
        'customers_on_location' => true,
        'has_time_module' => false,
        'time_roster_enabled' => false,
        'time_gps_visits' => true,
        'time_gps_visit_radius_meters' => 100,
        'billing_plan' => 'checkmate',
        'billing_active_until' => now()->addMonth(),
    ], $attrs));
}

function checkmateWorker(Tenant $tenant): Worker
{
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);

    return Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
}

function checkmateCustomerLocation(Tenant $tenant, array $attrs = []): Location
{
    $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);

    return Location::factory()->create(array_merge([
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
    ], $attrs));
}

it('provisioneert het checkmate-plan met GPS-bezoeken en een Clock Point', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => false,
        'time_gps_visits' => false,
    ]);
    $admin = User::factory()->admin()->for($tenant)->create();

    $fresh = app(ActivateSubscriptionPlanAction::class)
        ->handle($admin, $tenant, 'checkmate', 'platform')
        ->fresh();

    expect($fresh->checkmateMode())->toBeTrue()
        ->and($fresh->customersOnLocation())->toBeTrue()
        ->and($fresh->hasTimeModule())->toBeFalse()
        ->and($fresh->timeRosterEnabled())->toBeFalse()
        ->and($fresh->allowsGpsWorkVisits())->toBeTrue()
        ->and($fresh->gpsVisitRadiusMeters())->toBe(100)
        // CIAO staat meteen aan (essentie van Checkmate); tenant vult het
        // ondernemingsnummer later in via Instellingen.
        ->and($fresh->presenceComplianceEnabled())->toBeTrue()
        ->and($fresh->presenceComplianceScope())->toBe(\App\Enums\PresenceComplianceScope::CiaoCleaning)
        ->and($fresh->billing_seats_qty)->toBeGreaterThanOrEqual(1)
        // includes_facility=false maar een Clock Point is er wél (device-linking).
        ->and(ClockPoint::query()->where('tenant_id', $fresh->id)->count())->toBeGreaterThanOrEqual(1)
        // Stille defaultcategorie — geen categorie-onboarding in Checkmate-UI.
        ->and(Category::query()->where('tenant_id', $fresh->id)->where('name', CheckmateDefaultCategoryCatalog::SOURCE_NAME)->exists())->toBeTrue();

    $category = Category::query()
        ->where('tenant_id', $fresh->id)
        ->where('name', CheckmateDefaultCategoryCatalog::SOURCE_NAME)
        ->with('translations')
        ->firstOrFail();

    expect($category->original_language)->toBe(CheckmateDefaultCategoryCatalog::SOURCE_LOCALE);

    foreach (CheckmateDefaultCategoryCatalog::namesByLocale() as $locale => $name) {
        if ($locale === CheckmateDefaultCategoryCatalog::SOURCE_LOCALE) {
            continue;
        }
        $row = $category->translations->firstWhere('locale', $locale);
        expect($row)->not->toBeNull()
            ->and($row->name)->toBe($name)
            ->and($row->status)->toBe(\App\Enums\CategoryTranslationStatus::Completed);
    }
});

it('maakt klant + werkadres aan voor een worker en isoleert per tenant', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);

    $result = app(CreateCustomerWithLocationAction::class)->handle($worker, [
        'customer_name' => 'Bakkerij Peeters',
        'street' => 'Kerkstraat',
        'house_number' => '12',
        'postal_code' => '2000',
        'city' => 'Antwerpen',
        'latitude' => 51.22,
        'longitude' => 4.40,
    ]);

    $siteUnit = $result['location']->units()->first();

    expect($result['customer']->tenant_id)->toBe($tenant->id)
        ->and($result['location']->customer_id)->toBe($result['customer']->id)
        ->and($result['location']->tenant_id)->toBe($tenant->id)
        ->and($result['location']->hasWorkVisitPin())->toBeTrue()
        ->and($result['location']->units()->count())->toBe(1)
        ->and($siteUnit?->is_site_unit)->toBeTrue()
        ->and($siteUnit?->category_id)->not->toBeNull()
        ->and(Category::query()->where('tenant_id', $tenant->id)->where('name', CheckmateDefaultCategoryCatalog::SOURCE_NAME)->exists())->toBeTrue();
});

it('weigert worker-flow met klant van een andere tenant', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);

    $other = Tenant::factory()->create();
    $foreignCustomer = Customer::factory()->create(['tenant_id' => $other->id]);

    expect(fn () => app(CreateCustomerWithLocationAction::class)->handle($worker, [
        'customer_id' => $foreignCustomer->id,
        'latitude' => 51.22,
        'longitude' => 4.40,
    ]))->toThrow(InvalidArgumentException::class, 'customer_not_found');
});

it('vereist GPS voor klant-aanmaak onderweg', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);

    expect(fn () => app(CreateCustomerWithLocationAction::class)->handle($worker, [
        'customer_name' => 'Klant Zonder GPS',
        'latitude' => null,
        'longitude' => null,
    ]))->toThrow(InvalidArgumentException::class, 'visit_gps_required');
});

it('toont een zachte dedup-nudge binnen de eigen tenant', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Bakkerij Peeters']);
    Customer::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Fietsenmaker Jan']);

    $other = Tenant::factory()->create();
    Customer::factory()->create(['tenant_id' => $other->id, 'name' => 'Bakkerij Janssens']);

    $matches = app(SuggestCustomerNameMatchesAction::class)
        ->handle((int) $tenant->id, 'Bakkerij Peeter');

    expect($matches->pluck('name')->all())->toBe(['Bakkerij Peeters']);
});

it('verwijdert een klant met lege locatie, maar niet met bezoeken', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->for($tenant)->create();
    $worker = checkmateWorker($tenant);

    $empty = Customer::factory()->create(['tenant_id' => $tenant->id]);
    $withEmptyLocation = Customer::factory()->create(['tenant_id' => $tenant->id]);
    $emptyLocation = Location::factory()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $withEmptyLocation->id,
    ]);
    app(\App\Actions\Locations\EnsureSiteUnitForLocationAction::class)->handle(
        $emptyLocation,
        (int) $tenant->id,
        (int) $admin->id,
    );

    $withVisit = Customer::factory()->create(['tenant_id' => $tenant->id]);
    $visitedLocation = Location::factory()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $withVisit->id,
        'latitude' => 51.05,
        'longitude' => 3.73,
    ]);
    WorkVisit::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_shift_id' => WorkShift::factory()->create([
            'tenant_id' => $tenant->id,
            'worker_id' => $worker->id,
        ])->id,
        'unit_id' => null,
        'location_id' => $visitedLocation->id,
    ]);

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->assertSee('deleteCustomer('.$empty->id.')')
        ->assertSee('deleteCustomer('.$withEmptyLocation->id.')')
        ->assertDontSee('deleteCustomer('.$withVisit->id.')')
        ->call('deleteCustomer', $empty->id)
        ->call('deleteCustomer', $withEmptyLocation->id);

    expect(Customer::find($empty->id))->toBeNull()
        ->and(Customer::find($withEmptyLocation->id))->toBeNull()
        ->and(Location::find($emptyLocation->id))->toBeNull()
        ->and(Customer::find($withVisit->id))->not->toBeNull()
        ->and(Location::find($visitedLocation->id))->not->toBeNull();

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->call('deleteCustomer', $withVisit->id);

    expect(Customer::find($withVisit->id))->not->toBeNull();
});

it('start een werkbezoek op een klantlocatie binnen de straal', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $location = checkmateCustomerLocation($tenant, [
        'latitude' => 51.05,
        'longitude' => 3.73,
    ]);

    app(ClockInAction::class)->handle($worker, $clockPoint);
    $visit = app(StartWorkVisitAction::class)->handle($worker, $location, 51.0505, 3.7305);

    expect($visit->isOpen())->toBeTrue()
        ->and($visit->location_id)->toBe($location->id)
        ->and($visit->unit_id)->toBeNull();
});

it('blokkeert een werkbezoek buiten de straal (geen soft-fail)', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $location = checkmateCustomerLocation($tenant, [
        'latitude' => 51.05,
        'longitude' => 3.73,
    ]);

    app(ClockInAction::class)->handle($worker, $clockPoint);

    expect(fn () => app(StartWorkVisitAction::class)->handle($worker, $location, 51.10, 3.73))
        ->toThrow(InvalidArgumentException::class, 'visit_unit_out_of_range');
});

it('weigert een werkbezoek op een klantlocatie zonder pin', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $location = checkmateCustomerLocation($tenant, [
        'latitude' => null,
        'longitude' => null,
    ]);

    app(ClockInAction::class)->handle($worker, $clockPoint);

    expect(fn () => app(StartWorkVisitAction::class)->handle($worker, $location, 51.05, 3.73))
        ->toThrow(InvalidArgumentException::class, 'unit_visit_pin_missing');
});

it('suggereert enkel klant-werkadressen voor checkmate — geen legacy locaties of units', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);

    $customerLocation = checkmateCustomerLocation($tenant, [
        'name' => 'Klant werkadres',
        'latitude' => 51.05,
        'longitude' => 3.73,
    ]);
    Location::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Legacy locatie',
        'latitude' => 51.0501,
        'longitude' => 3.7301,
    ]);
    $legacyLocation = Location::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Legacy met unit',
        'latitude' => 51.0502,
        'longitude' => 3.7302,
    ]);
    Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $legacyLocation->id,
        'latitude' => 51.0502,
        'longitude' => 3.7302,
    ]);

    $suggestions = app(SuggestNearbyClockUnitsAction::class)->handle($worker, 51.05, 3.73);

    expect($suggestions)->toHaveCount(1)
        ->and($suggestions[0]->locationId)->toBe($customerLocation->id);
});

it('weigert een werkbezoek op een legacy-locatie zonder klant', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $legacy = Location::factory()->create([
        'tenant_id' => $tenant->id,
        'latitude' => 51.05,
        'longitude' => 3.73,
    ]);

    app(ClockInAction::class)->handle($worker, $clockPoint);

    expect(fn () => app(StartWorkVisitAction::class)->handle($worker, $legacy, 51.05, 3.73))
        ->toThrow(InvalidArgumentException::class, 'visit_requires_customer_location');
});

it('toont in checkmate geen geplande-bezoekenlijst maar wel de klant-zoekknop', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $team = $worker->team;

    WorkerVerification::markVerified($team, $worker);
    WorkerDeviceSession::bindRememberedWorker($team, $worker);
    app(ClockInAction::class)->handle($worker, $clockPoint);

    $html = Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertSee(__('time.portal.today.title_checkmate'))
        ->assertSee(__('time.portal.clock.find_nearby_customer'))
        ->assertDontSee('x-show="!hasStartWorkInRange()" x-cloak', false)
        ->assertSee('x-teleport="body"', false)
        ->assertDontSee(__('time.portal.today.empty'))
        ->assertDontSee(__('time.portal.today.title'))
        ->html();

    // Dubbele quotes in x-data breken het attribuut; Safari toont de JS dan als tekst.
    expect($html)->toMatch('/x-data="[^"]*refreshHere\(\)[^"]*geolocation[^"]*"/s');
});

it('kleurt het statusblok groen met ingeklokt-icoon na inklokken', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $team = $worker->team;

    WorkerVerification::markVerified($team, $worker);
    WorkerDeviceSession::bindRememberedWorker($team, $worker);

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertSee('data-clock-state="out"', false)
        ->assertSee('wp-portal-now__divider', false)
        ->assertDontSee('wp-portal-now--clocked', false)
        ->assertSee(__('time.portal.now.status_out'), false);

    app(ClockInAction::class)->handle($worker, $clockPoint);

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertSee('wp-portal-now--clocked', false)
        ->assertSee('data-clock-state="in"', false)
        ->assertSee(__('time.portal.now.status_in', ['time' => now()->format('H:i')]), false)
        ->assertDontSee('data-clock-state="out"', false);
});

it('legt bij Pauze starten uit hoeveel pauze automatisch wordt afgetrokken', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $worker->team->update(['required_break_minutes' => 30]);

    $shift = app(ClockInAction::class)->handle($worker, $clockPoint);
    $view = function (mixed $open) use ($worker, $clockPoint, $tenant) {
        return view('partials.wp-portal-now', [
            'verifiedWorker' => $worker,
            'openShift' => $open,
            'lastClosedShift' => null,
            'portalClockPoint' => $clockPoint,
            'canPunch' => true,
            'checkmateMode' => true,
            'punchGrantSeconds' => 0,
            'tenantName' => $tenant->name,
            'gpsVisits' => false,
            'onSiteGuidance' => [],
            'absenceClockInKind' => null,
            'todayClockAlert' => null,
        ])->render();
    };

    $hint = e(__('time.portal.clock.break_hint', ['min' => 30]));
    expect($view($shift->fresh(['openBreak', 'breaks', 'team'])))->not->toContain($hint);

    $shift->forceFill([
        'clock_in_at' => now()->subHours((int) config('time.break_reminder_hours')),
    ])->save();

    expect($view($shift->fresh(['openBreak', 'breaks', 'team'])))->toContain($hint);

    $worker->team->update(['required_break_minutes' => 0]);

    expect($view($shift->fresh(['openBreak', 'breaks', 'team'])))->not->toContain($hint);
});

it('verbergt de pauzeherinnering nadat er één pauze is genomen', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $worker->team->update(['required_break_minutes' => 30]);

    $shift = app(ClockInAction::class)->handle($worker, $clockPoint);
    app(StartWorkBreakAction::class)->handle($worker, $shift);
    app(EndWorkBreakAction::class)->handle($worker, $shift);

    $open = $shift->fresh(['openBreak', 'breaks', 'team']);
    $html = view('partials.wp-portal-now', [
        'verifiedWorker' => $worker,
        'signedInAt' => now(),
        'openShift' => $open,
        'lastClosedShift' => null,
        'clockPointId' => $clockPoint->id,
        'canPunch' => true,
        'tenantName' => $tenant->name,
        'gpsVisits' => false,
        'onSiteGuidance' => [],
        'absenceClockInKind' => 'leave',
        'todayClockAlert' => null,
    ])->render();

    expect($html)
        ->not->toContain(__('time.portal.clock.break_hint', ['min' => 30]))
        ->not->toContain(__('time.portal.clock.start_break'))
        ->and(fn () => app(StartWorkBreakAction::class)->handle($worker, $open))
        ->toThrow(\InvalidArgumentException::class, 'break_already_taken');
});

it('laat de ingeklokt-flash na twee seconden automatisch verdwijnen', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $team = $worker->team;

    WorkerVerification::markVerified($team, $worker);
    WorkerDeviceSession::bindRememberedWorker($team, $worker);

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->call('clockIn')
        ->assertSet('flashMessageKey', 'time.portal.clock.clocked_in_at_tenant')
        ->assertSee('setTimeout(() => hide = true, 3000)', false);
});

it('toont geen teamleader-tegel aan een gewone uitvoerder', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $team = $worker->team;

    WorkerVerification::markVerified($team, $worker);
    WorkerDeviceSession::bindRememberedWorker($team, $worker);

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertDontSee('openTeamleader', false)
        ->call('openTeamleader')
        ->assertDontSee(__('portal.teamleader.page_title'), false);
});

it('verbergt teamleader-functies achter een tegel op het checkmate-portaal', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $leader = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_teamleader' => true,
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    WorkerVerification::markVerified($team, $leader);
    WorkerDeviceSession::bindRememberedWorker($team, $leader);

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertSee('openTeamleader', false)
        ->assertDontSee('toggleReleasePanel', false)
        ->assertDontSee(__('portal.teamleader.page_subtitle'), false)
        ->call('openTeamleader')
        ->assertSee(__('portal.teamleader.page_subtitle'), false)
        ->call('closeTeamleader')
        ->assertDontSee(__('portal.teamleader.page_subtitle'), false)
        ->assertSee('openTeamleader', false);
});

it('laat een teamleader enkel een zelf net aangemaakte uitvoerder verwijderen', function () {
    $tenant = checkmateTenant(['billing_seats_qty' => 10]);
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $leader = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_teamleader' => true,
    ]);
    $otherLeader = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_teamleader' => true,
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    WorkerVerification::markVerified($team, $leader);
    WorkerDeviceSession::bindRememberedWorker($team, $leader);

    // Door admin aangemaakt (created_by_worker_id = null) → niet verwijderbaar.
    $adminWorker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);

    // Door een andere teamleader aangemaakt → niet verwijderbaar.
    $otherLeaderWorker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'created_by_worker_id' => $otherLeader->id,
    ]);

    // Zelf aangemaakt, maar ouder dan 24 uur → niet verwijderbaar.
    $oldWorker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'created_by_worker_id' => $leader->id,
        'created_at' => now()->subDays(2),
    ]);

    $component = Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->call('removeWorker', $adminWorker->id)
        ->call('removeWorker', $otherLeaderWorker->id)
        ->call('removeWorker', $oldWorker->id)
        // De lijst toont het hele actieve team (o.a. voor foto's); verwijderen blijft beperkt.
        ->assertViewHas('teamWorkers', fn ($list) => $list->count() === 5);

    expect(Worker::find($adminWorker->id))->not->toBeNull()
        ->and(Worker::find($otherLeaderWorker->id))->not->toBeNull()
        ->and(Worker::find($oldWorker->id))->not->toBeNull();

    // Zelf net aangemaakt via het portaal → wél verwijderbaar.
    $component
        ->set('newWorkerFirstName', 'Nieuwe')
        ->set('newWorkerLastName', 'Collega')
        ->call('addWorker');

    $newWorker = Worker::where('internal_team_id', $team->id)
        ->where('first_name', 'Nieuwe')
        ->firstOrFail();
    expect((int) $newWorker->created_by_worker_id)->toBe($leader->id);

    $component->assertViewHas('teamWorkers', fn ($list) => $list->count() === 6 && $list->contains('id', $newWorker->id))
        ->call('removeWorker', $newWorker->id);

    expect(Worker::find($newWorker->id))->toBeNull();
});

it('vindt checkmate-uitvoerders ondanks legacy-locatiebeperking op het clock point', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);

    // Worker heeft een facility-erfenis: toegewezen locatie ≠ clock-point-locatie.
    $legacyLocation = Location::factory()->create(['tenant_id' => $tenant->id]);
    $worker->forceFill(['clocks_all_locations' => false])->save();
    $worker->locations()->sync([$legacyLocation->id]);
    $clockPointLocation = Location::factory()->create(['tenant_id' => $tenant->id]);
    ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $clockPointLocation->id,
    ]);

    $result = app(ResolveWorkerIdentityForTenantAction::class)->handle(
        $tenant->id,
        (string) $worker->first_name,
        (string) $worker->last_name,
        (int) $clockPointLocation->id,
    );

    expect($result['status'])->not->toBe(WorkerIdentityStatus::NotFound)
        ->and($result['worker']->id)->toBe($worker->id);
});

it('respecteert de locatiebeperking nog wel voor facility-tenants', function () {
    $tenant = Tenant::factory()->create(['checkmate_mode' => false]);
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $workerLocation = Location::factory()->create(['tenant_id' => $tenant->id]);
    $worker->forceFill(['clocks_all_locations' => false])->save();
    $worker->locations()->sync([$workerLocation->id]);
    $otherLocation = Location::factory()->create(['tenant_id' => $tenant->id]);

    $result = app(ResolveWorkerIdentityForTenantAction::class)->handle(
        $tenant->id,
        (string) $worker->first_name,
        (string) $worker->last_name,
        (int) $otherLocation->id,
    );

    expect($result['status'])->toBe(WorkerIdentityStatus::NotFound);
});

it('weigert een werkbezoek op een werkadres van een inactieve klant', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $location = checkmateCustomerLocation($tenant, [
        'latitude' => 51.05,
        'longitude' => 3.73,
    ]);
    $location->customer->update(['is_active' => false]);

    app(ClockInAction::class)->handle($worker, $clockPoint);

    expect(fn () => app(StartWorkVisitAction::class)->handle($worker, $location, 51.05, 3.73))
        ->toThrow(InvalidArgumentException::class, 'visit_requires_customer_location');
});

it('queue-t geen CIAO-inzendingen vóór activering en backfillt nooit', function () {
    $tenant = checkmateTenant(['enterprise_number' => '0123456789']);
    Tenancy::actAs($tenant->id);
    $worker = checkmateWorker($tenant);
    $location = checkmateCustomerLocation($tenant, [
        'latitude' => 51.05,
        'longitude' => 3.73,
        'contractual_relationship_reference' => '1Y1003SQ5VSSZ',
    ]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
    ]);

    // Pending: aanvraag ingediend maar nog niet bevestigd → geen submissions.
    app(ClockInAction::class)->handle($worker, $clockPoint);
    expect(PresenceSubmission::query()->count())->toBe(0);

    // Activatie ná het event: compliance geldt op event-tijd, dus deze
    // pre-activatie-shift mag nooit alsnog een inzending krijgen.
    $tenant->update([
        'presence_compliance_enabled' => true,
        'presence_compliance_scope' => PresenceComplianceScope::CiaoCleaning->value,
        'presence_rsz_client_id' => 'test-client',
        'presence_rsz_private_key' => 'test-key',
    ]);

    expect(PresenceSubmission::query()->count())->toBe(0);

    // Nieuwe events na activering wél: visit-start queue-t een CIAO-inzending.
    app(StartWorkVisitAction::class)->handle($worker, $location, 51.05, 3.73);
    expect(PresenceSubmission::query()->count())->toBeGreaterThanOrEqual(1);
});

it('registreert een CIAO self-service aanvraag en houdt pending-status', function () {
    Mail::fake();
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);

    $fresh = app(RequestPresenceComplianceAction::class)->handle($tenant, [
        'enterprise_number' => '0123.456.789',
    ], null);

    expect($fresh->presenceComplianceRequested())->toBeTrue()
        ->and($fresh->presence_compliance_enabled)->toBeFalse()
        ->and($fresh->enterprise_number)->toBe('0123456789')
        ->and($fresh->presence_compliance_scope)->toBe(PresenceComplianceScope::CiaoCleaning->value)
        ->and($fresh->presenceComplianceEnabled())->toBeFalse();

    Mail::assertSent(\App\Mail\PresenceComplianceRequestedMail::class);

    // Dubbele aanvraag is een no-op fout.
    expect(fn () => app(RequestPresenceComplianceAction::class)->handle($tenant->fresh(), [
        'enterprise_number' => '0123456789',
    ]))->toThrow(InvalidArgumentException::class, 'presence_request_pending');
});

it('weigert een KBO-nummer met BE-prefix bij de CIAO-aanvraag', function () {
    Mail::fake();
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);

    expect(fn () => app(RequestPresenceComplianceAction::class)->handle($tenant, [
        'enterprise_number' => 'BE0123.456.789',
    ]))->toThrow(InvalidArgumentException::class, 'enterprise_number_invalid');

    expect($tenant->fresh()->enterprise_number)->toBeNull()
        ->and($tenant->fresh()->presenceComplianceRequested())->toBeFalse();
    Mail::assertNothingSent();

    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('enterpriseNumber', 'BE0123456789')
        ->call('requestPresenceCompliance')
        ->assertHasErrors(['enterpriseNumber'])
        ->assertSee(__('settings.errors.enterprise_number_invalid'), false)
        ->assertSessionMissing('success');

    expect($tenant->fresh()->presenceComplianceRequested())->toBeFalse();
    Mail::assertNothingSent();
});

it('toont een fout bij een KBO-nummer met BE-prefix en slaat het niet op', function () {
    $tenant = checkmateTenant([
        'presence_compliance_enabled' => true,
        'enterprise_number' => '0987654321',
    ]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('enterpriseNumber', 'BE0123456789')
        ->call('savePresenceCompliance')
        ->assertHasErrors(['enterpriseNumber'])
        ->assertSee(__('settings.errors.enterprise_number_invalid'), false)
        ->assertSessionMissing('success');

    expect($tenant->fresh()->enterprise_number)->toBe('0987654321');

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('enterpriseNumber', '0123.456.789')
        ->call('savePresenceCompliance')
        ->assertHasNoErrors()
        ->assertSee(__('settings.presence.saved'), false);

    expect($tenant->fresh()->enterprise_number)->toBe('0123456789');
});

it('vereist een ondernemingsnummer voor de CIAO-aanvraag', function () {
    Mail::fake();
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);

    expect(fn () => app(RequestPresenceComplianceAction::class)->handle($tenant, [
        'enterprise_number' => '',
    ]))->toThrow(InvalidArgumentException::class, 'enterprise_number_required');
});

it('bevestigt CIAO via de platform-toggle en wist de pending-status', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    // Pending-state (spec §6): scope gezet + enabled uit — geen statuskolom.
    $tenant->update([
        'enterprise_number' => '0123456789',
        'presence_compliance_scope' => PresenceComplianceScope::CiaoCleaning->value,
    ]);

    expect($tenant->fresh()->presenceComplianceRequested())->toBeTrue();

    app(\App\Actions\Platform\TogglePresenceComplianceAction::class)->handle($tenant);

    $fresh = $tenant->fresh();
    expect($fresh->presence_compliance_enabled)->toBeTrue()
        ->and($fresh->presenceComplianceRequested())->toBeFalse();
});

it('zet CIAO aan bij checkmate-entitlements en toont de KBO-nudge tot het nummer ingevuld is', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    Tenancy::actAs($tenant->id);

    // Zelfde pad als onboarding/plan-activatie.
    app(ApplyPlanEntitlementsAction::class)->handle($tenant);
    $tenant->refresh();

    expect($tenant->presenceComplianceEnabled())->toBeTrue()
        ->and($tenant->presenceComplianceScope())->toBe(PresenceComplianceScope::CiaoCleaning)
        ->and($tenant->presenceComplianceRequested())->toBeFalse();

    // Instellingen tonen de actieve CIAO-sectie, niet het aanvraagformulier.
    $this->actingAs($admin)
        ->get('/settings')
        ->assertOk()
        ->assertSee(__('settings.presence.save'), false)
        ->assertDontSee(__('settings.presence.request_submit'), false);

    // CIAO aan maar nog geen KBO → pulserende nudge op het dashboard, CTA opent CIAO-sectie.
    $this->get('/dashboard')
        ->assertOk()
        ->assertSee(__('dashboard.checkmate.ciao.missing_employer_title'), false)
        ->assertSee('wp-card--prio-pulse', false)
        ->assertSee(route('settings.index', ['open' => 'presence']), false);

    $this->get(route('settings.index', ['open' => 'presence']))
        ->assertOk()
        ->assertSee('id="settings-presence"', false)
        ->assertSee('open: true', false);

    // KBO ingevuld → nudge weg (unsetRelation: de guard-cache houdt de oude
    // tenant-relatie vast, zelfde patroon als Dashboard-mutaties).
    $tenant->update(['enterprise_number' => '0123456789']);
    $admin->unsetRelation('tenant');
    $this->get('/dashboard')
        ->assertOk()
        ->assertDontSee(__('dashboard.checkmate.ciao.missing_employer_title'), false);
});

it('laat seat-qty wijzigen maar niet onder het actieve aantal', function () {
    $tenant = checkmateTenant([
        'billing_plan' => 'checkmate',
        'billing_active_until' => now()->addMonth(),
        'billing_seats_qty' => 3,
    ]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->for($tenant)->create();
    checkmateWorker($tenant);
    checkmateWorker($tenant); // admin + 2 workers = 3 actieve seats

    // Verminderen naar exact het actieve aantal is toegestaan.
    $fresh = app(UpdateBillingSeatsQtyAction::class)->handle($tenant->fresh(), 3, (int) $admin->id);
    expect($fresh->billing_seats_qty)->toBe(3);

    // Onder het actieve aantal → fout.
    expect(fn () => app(UpdateBillingSeatsQtyAction::class)->handle($tenant->fresh(), 2, (int) $admin->id))
        ->toThrow(InvalidArgumentException::class, 'seats_qty_below_active');
});

it('verbergt units-sectie en categoriefilter voor checkmate', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->for($tenant)->create();
    $location = checkmateCustomerLocation($tenant);
    Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
    ]);

    $this->actingAs($admin)
        ->get(route('units.index'))
        ->assertOk()
        ->assertDontSee('id="units-category-filter"', false)
        ->assertSee('id="units-location-filter"', false);

    $this->actingAs($admin)
        ->get(route('locations.show', $location))
        ->assertOk()
        ->assertDontSee(__('locations.units_subtitle'), false)
        ->assertDontSee(__('locations.units_add'), false)
        ->assertDontSee(__('locations.bulk_add'), false)
        ->assertDontSee(__('locations.units.filters.category'), false);
});

it('verbergt documenten en mededelingen op locatie-detail voor checkmate', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->for($tenant)->create();
    $location = checkmateCustomerLocation($tenant);

    $this->actingAs($admin)
        ->get(route('locations.show', $location))
        ->assertOk()
        ->assertDontSee(__('locations.documents.subtitle'), false)
        ->assertDontSee(__('locations.announcements.subtitle'), false)
        ->assertDontSee(__('locations.documents.add'), false)
        ->assertDontSee(__('locations.announcements.add'), false);

    $facility = Tenant::factory()->create([
        'checkmate_mode' => false,
        'trial_ends_at' => now()->addDays(14),
    ]);
    Tenancy::actAs($facility->id);
    $facilityAdmin = User::factory()->admin()->for($facility)->create();
    $facilityLocation = Location::factory()->create(['tenant_id' => $facility->id]);

    $this->actingAs($facilityAdmin)
        ->get(route('locations.show', $facilityLocation))
        ->assertOk()
        ->assertSee(__('locations.documents.subtitle'), false)
        ->assertSee(__('locations.announcements.subtitle'), false);
});

it('houdt het uurrooster uit bij checkmate, ook als de Time-vlag nog aanstaat', function () {
    $tenant = checkmateTenant([
        'has_time_module' => true,
        'time_roster_enabled' => true,
    ]);

    expect($tenant->timeRosterEnabled())->toBeFalse();

    $admin = User::factory()->admin()->for($tenant)->create();
    $this->actingAs($admin)
        ->get('/dashboard')
        ->assertOk()
        ->assertDontSee('href="'.url('/time/schedule').'"', false)
        ->assertDontSee('href="'.url('/time/absence-requests').'"', false);
});

it('blokkeert niet-whitelist admin-routes voor checkmate-tenants', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    $this->actingAs($admin);

    $this->get('/issues')->assertNotFound();
    $this->get('/esg')->assertNotFound();
    $this->get('/time/schedule')->assertNotFound();
    $this->get('/time/absence-requests')->assertNotFound();

    // Whitelist blijft bereikbaar (incl. Plaatsen: klanten/locaties/units).
    $this->get('/klanten')->assertOk();
    $this->get('/locations')->assertOk();
    $this->get('/units')->assertOk();
    $this->get('/workers')->assertOk();
    // Uitvoerder-rij linkt naar het beheer; de lijst stuurt door naar de teampagina.
    $worker = checkmateWorker($tenant);
    $this->get('/team?section=teams&worker='.$worker->id)
        ->assertRedirect(route('team.show', ['internalTeam' => $worker->internal_team_id, 'worker' => $worker->id]));
    $this->get(route('team.show', $worker->internal_team_id))->assertOk();
    $this->get('/settings')
        ->assertOk()
        ->assertSee('id="settings-presence"', false)
        ->assertSee('wire:submit="saveTimeClockSecurity"', false)
        ->assertDontSee('wire:submit="saveTimeRoster"', false);
    $this->get('/subscription')->assertOk();
    $this->get('/time/presence')->assertOk();
    $this->get('/time/shifts')->assertOk();
    $this->get('/time/ciao')->assertOk();
    $this->get('/time/clock-points')->assertOk();

    // Sidebar: Plaatsen = Klanten + Locaties (geen Units/Categorieën in menu).
    $this->get('/dashboard')
        ->assertOk()
        ->assertSee(__('common.nav.places'), false)
        ->assertSee(__('locations.title'), false)
        ->assertDontSee(__('locations.categories.title'), false)
        ->assertDontSee('section=categories', false)
        ->assertDontSee('href="'.url('/units').'"', false);
});

it('linkt op toegestane time-pagina’s nooit naar gated routes voor checkmate', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    $this->actingAs($admin);

    $gated = ['/time/schedule', '/time/absence-requests', '/time/shift-types', '/time/alarms'];

    foreach (['/time/presence', '/time/shifts', '/time/ciao', '/time/clock-points'] as $page) {
        $response = $this->get($page)->assertOk();

        foreach ($gated as $path) {
            $response->assertDontSee('href="http://localhost'.$path, false);
        }
    }
});

it('verbergt werkmenu en configuratie-overzicht op instellingen voor checkmate', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();

    $this->actingAs($admin)
        ->get('/settings')
        ->assertOk()
        ->assertSee(__('settings.org.title'), false)
        ->assertDontSee('settings-config-overview', false)
        ->assertDontSee('loadConfigOverview', false)
        ->assertDontSee('saveWorkMenuSettings', false)
        ->assertDontSee(__('settings.config_overview.title'), false)
        ->assertDontSee(__('settings.work_menu.title'), false)
        ->assertDontSee(__('settings.notifications.title'), false)
        ->assertDontSee(__('settings.notifications.new_qr_issue_label'), false)
        ->assertDontSee(__('settings.time_clock.evacuation_list'), false);

    $facilityTenant = Tenant::factory()->create([
        'checkmate_mode' => false,
        'has_time_module' => true,
        'trial_ends_at' => now()->addDays(14),
    ]);
    $facilityAdmin = User::factory()->admin()->for($facilityTenant)->create();

    $this->actingAs($facilityAdmin)
        ->get('/settings')
        ->assertOk()
        ->assertSee('settings-config-overview', false)
        ->assertSee('saveWorkMenuSettings', false)
        ->assertSee(__('settings.config_overview.title'), false)
        ->assertSee(__('settings.work_menu.title'), false)
        ->assertSee(__('settings.notifications.title'), false)
        ->assertSee(__('settings.notifications.new_qr_issue_label'), false)
        ->assertSee(__('settings.time_clock.evacuation_list'), false);
});

it('houdt bij checkmate één Clock Point zonder locatie, aanmaken of deactiveren', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->for($tenant)->create();

    app(\App\Actions\Time\EnsureDefaultClockPointAction::class)->handle(
        $tenant,
        __('team.clock_point_qr.default_name'),
        (int) $admin->id,
    );

    $clockPoint = ClockPoint::query()->where('tenant_id', $tenant->id)->firstOrFail();
    expect($clockPoint->is_active)->toBeTrue()
        ->and($clockPoint->location_id)->toBeNull();

    expect(fn () => app(CreateClockPointAction::class)->handle($tenant, [
        'name' => 'Extra',
        'is_active' => true,
    ], (int) $admin->id))->toThrow(InvalidArgumentException::class, 'checkmate_single_clock_point');

    expect(fn () => app(SetClockPointActiveAction::class)->handle($clockPoint, false, (int) $admin->id))
        ->toThrow(InvalidArgumentException::class, 'checkmate_cannot_deactivate_clock_point');

    $location = checkmateCustomerLocation($tenant);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'is_site_unit' => false,
    ]);
    $updated = app(UpdateClockPointAction::class)->handle($clockPoint, [
        'name' => $clockPoint->name,
        'location_id' => $location->id,
        'unit_id' => $unit->id,
        'sort_order' => 5,
    ], (int) $admin->id);

    expect($updated->location_id)->toBeNull()
        ->and($updated->unit_id)->toBeNull()
        ->and($updated->sort_order)->toBe((int) $clockPoint->sort_order);

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->assertDontSee('wire:click="openCreate"', false)
        ->assertDontSee('wire:click="setActive('.$clockPoint->id.', false)"', false)
        ->assertSee(\App\Support\PageHelp::for('checkmate.clock_points')['actions'][0]['label'], false)
        ->assertDontSee(\App\Support\PageHelp::for('time.clock_points')['actions'][4]['label'], false)
        ->call('openEdit', $clockPoint->id)
        ->assertDontSee('id="cp-location"', false)
        ->assertDontSee('id="cp-unit"', false)
        ->assertDontSee('id="cp-sort"', false)
        ->call('openCreate')
        ->assertForbidden();
});

it('verbergt Manueel inklokken op Time-pagina’s voor checkmate', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();

    foreach (['/time/shifts', '/time/presence'] as $page) {
        $this->actingAs($admin)
            ->get($page)
            ->assertOk()
            ->assertDontSee('openManualClockIn', false)
            ->assertDontSee(__('time.manual_clock_in.button'), false);
    }

    $facilityTenant = Tenant::factory()->create([
        'checkmate_mode' => false,
        'has_time_module' => true,
        'trial_ends_at' => now()->addDays(14),
    ]);
    $facilityAdmin = User::factory()->admin()->for($facilityTenant)->create();

    foreach (['/time/shifts', '/time/presence'] as $page) {
        $this->actingAs($facilityAdmin)
            ->get($page)
            ->assertOk()
            ->assertSee('openManualClockIn', false);
    }
});

it('verbergt locatiebeperking in uitvoerder- en team-modals voor checkmate', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    $worker = checkmateWorker($tenant);

    Livewire::actingAs($admin)
        ->test(TeamPage::class)
        ->call('openEditWorker', $worker->id)
        ->assertDontSee('toggleWorkerLocationsPanel', false)
        ->assertDontSee(__('team.workers.modal.locations_summary_all'), false);

    Livewire::actingAs($admin)
        ->test(TeamPage::class)
        ->call('openCreateTeam')
        ->assertDontSee('teamClocksAllLocations', false)
        ->assertDontSee(__('team.teams.modal.clocks_all_locations'), false)
        ->assertDontSee(__('team.teams.modal.categories_title'), false)
        ->assertDontSee(__('team.teams.modal.categories_subtitle'), false)
        ->assertDontSee(__('team.teams.modal.active'), false)
        ->assertDontSee('id="teamSortOrder"', false)
        ->assertDontSee('wire:model="teamSortOrder"', false);

    $facilityTenant = Tenant::factory()->create([
        'checkmate_mode' => false,
        'has_time_module' => true,
        'trial_ends_at' => now()->addDays(14),
    ]);
    $facilityAdmin = User::factory()->admin()->for($facilityTenant)->create();
    $facilityWorker = checkmateWorker($facilityTenant);

    Livewire::actingAs($facilityAdmin)
        ->test(TeamPage::class)
        ->call('openEditWorker', $facilityWorker->id)
        ->assertSee('toggleWorkerLocationsPanel', false);

    Livewire::actingAs($facilityAdmin)
        ->test(TeamPage::class)
        ->call('openCreateTeam')
        ->assertSee('teamClocksAllLocations', false);
});

it('laat facility-tenants ongemoeid door de checkmate-gate', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'checkmate_mode' => false,
        'trial_ends_at' => now()->addDays(14),
    ]);
    $admin = User::factory()->admin()->for($tenant)->create();
    $this->actingAs($admin);

    $this->get('/issues')->assertOk();
    $this->get('/klanten')->assertOk();
});

it('laat een tenant zelf het checkmate-plan kiezen op Abonnement', function () {
    config([
        'billing.allow_tenant_self_activation' => true,
        'stripe.enabled' => false,
    ]);

    $tenant = Tenant::factory()->create([
        'checkmate_mode' => false,
        'trial_ends_at' => now()->addDays(5),
    ]);
    $admin = User::factory()->admin()->for($tenant)->create();

    Livewire::actingAs($admin)
        ->test(Subscription::class)
        ->call('activatePlan', 'checkmate')
        ->assertHasNoErrors();

    $fresh = $tenant->fresh();

    expect($fresh->billing_plan)->toBe('checkmate')
        ->and($fresh->checkmateMode())->toBeTrue()
        ->and($fresh->hasTimeModule())->toBeFalse()
        ->and($fresh->timeRosterEnabled())->toBeFalse()
        ->and($fresh->allowsGpsWorkVisits())->toBeTrue()
        ->and($fresh->gpsVisitRadiusMeters())->toBe(100);
});

it('laat een superuser checkmate_trial toewijzen via Platform', function () {
    $super = User::factory()->superuser()->create();
    $tenant = Tenant::factory()->create([
        'checkmate_mode' => false,
        'trial_ends_at' => now()->addDays(5),
    ]);

    Livewire::actingAs($super)
        ->test(PlatformTenants::class)
        ->set('planInputs.'.$tenant->id, 'checkmate_trial')
        ->call('assignPlan', $tenant->id)
        ->assertHasNoErrors();

    $fresh = $tenant->fresh();

    expect($fresh->billing_plan)->toBe('checkmate_trial')
        ->and($fresh->checkmateMode())->toBeTrue()
        ->and($fresh->maxSeatsLimit())->toBe(25);
});

it('verbergt checkmate_trial uit de publieke catalogus maar niet uit Platform', function () {
    expect(BillingCatalogViewData::publicPlanKeys())
        ->toContain('checkmate')
        ->not->toContain('checkmate_trial');

    expect(BillingCatalogViewData::platformPlanKeys())
        ->toContain('checkmate')
        ->toContain('checkmate_trial');
});

it('toont Checkmate-abonnementscopy en 25 proef-seats i.p.v. Facility-limieten', function () {
    $tenant = checkmateTenant([
        'billing_plan' => null,
        'billing_active_until' => null,
        'trial_ends_at' => now()->addDays(29),
    ]);
    $admin = User::factory()->admin()->for($tenant)->create();

    expect($tenant->maxSeatsLimit())->toBe(25);

    $this->actingAs($admin)
        ->get(route('subscription.index'))
        ->assertOk()
        ->assertSee(__('subscription.checkmate_page.pricing_intro'), false)
        ->assertSee(__('subscription.checkmate_page.subtitle'), false)
        ->assertSee(__('subscription.checkmate_page.glossary.heading'), false)
        ->assertDontSee(__('subscription.pricing_intro'), false)
        ->assertDontSee(__('subscription.glossary.unit'), false)
        ->assertDontSee(__('subscription.status_module_time'), false);
});

it('toont het checkmate-dashboard met veldwerk-tegels en zonder facility-links', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    $worker = checkmateWorker($tenant);
    $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
    ]);
    WorkVisit::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_shift_id' => WorkShift::factory()->create([
            'tenant_id' => $tenant->id,
            'worker_id' => $worker->id,
        ])->id,
        'unit_id' => null,
        'location_id' => $location->id,
    ]);

    $dashboard = $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee(__('dashboard.checkmate.kpi.visits_today'))
        ->assertSee(__('dashboard.checkmate.recent.title'))
        ->assertSee($customer->name)
        ->assertDontSee('cm-action-clock_point', false)
        ->assertSeeInOrder([
            __('dashboard.checkmate.actions.presence_title'),
            __('dashboard.kpi.present_now'),
        ], false)
        ->assertSee(__('dashboard.checkmate.kpi.clock_point_qr'))
        ->assertDontSee(__('dashboard.add_issue'))
        ->assertDontSee(__('dashboard.recent.title'))
        ->assertDontSee(route('issues.index'));

    expect(substr_count($dashboard->getContent(), 'class="wp-kpis"'))->toBe(1);
});

it('zet een checkmate-tegel weg in Weggezette kaders', function () {
    $tenant = checkmateTenant();
    $user = User::factory()->admin()->for($tenant)->create();
    $other = User::factory()->admin()->for($tenant)->create();
    Tenancy::actAs($tenant->id);

    $dashboard = Livewire::actingAs($user)->test(Dashboard::class);
    $html = $dashboard->html();
    expect(substr_count($html, 'x-data="wpIntentTiles"'))->toBe(1)
        ->and(substr_count($html, 'data-wp-intent-root'))->toBe(1);

    $dashboard
        ->assertSeeHtml('data-wp-hide-method="hideCheckmateTile"')
        ->assertSeeInOrder([
            'data-wp-intent-tile="clock_point_qr"',
            'data-wp-intent-tile="hidden_checkmate_box"',
        ], false)
        ->assertSeeHtml('data-wp-intent-tile="add_customer"')
        ->assertSeeHtml('data-wp-intent-tile="present_now"')
        ->assertSee(__('dashboard.intent.hidden_box.empty'))
        ->call('hideCheckmateTile', 'new_issues')
        ->call('hideCheckmateTile', 'hidden_box')
        ->assertSeeHtml('data-wp-intent-tile="add_customer"')
        ->call('hideCheckmateTile', 'add_customer')
        ->assertDontSeeHtml('data-wp-intent-tile="add_customer"')
        ->assertSeeHtml('data-wp-intent-tile="present_now"')
        ->assertSee(__('dashboard.intent.hidden_box.one'))
        ->call('openHiddenCheckmateTiles')
        ->assertSet('showHiddenCheckmateTiles', true)
        ->assertSeeHtml('data-wp-intent-hidden="1"')
        ->call('restoreCheckmateTile', 'add_customer')
        ->assertSet('showHiddenCheckmateTiles', false)
        ->assertSeeHtml('data-wp-intent-tile="add_customer"');

    expect($user->refresh()->dashboard_hidden_checkmate_tiles)->toBe([])
        ->and($user->dashboard_hidden_kpis)->toBeNull()
        ->and($user->dashboard_hidden_tiles)->toBeNull();

    Livewire::actingAs($other)
        ->test(Dashboard::class)
        ->assertSeeHtml('data-wp-intent-tile="add_customer"')
        ->assertSee(__('dashboard.intent.hidden_box.empty'));
});

it('toont op de uitvoerders-tegel hoeveel actieve uitvoerders geen RRN hebben', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    $worker = checkmateWorker($tenant);

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee(__('dashboard.checkmate.kpi.workers_missing_ssin', ['count' => 1]));

    $worker->update(['ssin' => '85010112345']);

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertDontSee(__('dashboard.checkmate.kpi.workers_missing_ssin', ['count' => 1]));
});

it('toont een kaart met uitvoerders zonder rijksregisternummer en verbergt die na invullen', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    $worker = checkmateWorker($tenant);
    $worker->update([
        'first_name' => 'Rita',
        'last_name' => 'Peeters',
        'ssin' => null,
    ]);

    $link = route('team.index', ['section' => 'teams', 'worker' => $worker->id]);

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee(__('dashboard.checkmate.ssin.title'), false)
        ->assertSee('Rita Peeters', false)
        ->assertSee($link);

    $worker->update(['ssin' => '85010112345']);

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertDontSee('Rita Peeters', false)
        ->assertDontSee($link);
});

it('opent de Clock Point-QR-popup vanaf de KPI-tegel met pulse tot de eerste dienst', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->for($tenant)->create();

    $popup = Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.checkmate.kpi.clock_point_qr'), false)
        ->assertSee(__('dashboard.checkmate.kpi.clock_point_qr_body'), false)
        ->assertDontSee('cm-action-clock_point', false)
        ->assertDontSee(route('time.clock-points.index'), false)
        ->assertSee('wp-btn--prio-pulse', false)
        ->assertSee('wire:click="openCheckmateClockPointQr"', false)
        ->call('openCheckmateClockPointQr')
        ->assertSet('showCheckmateClockPointQrModal', true)
        ->assertSee(__('time.clock_points.qr.email.heading'), false)
        ->assertSee(__('time.clock_points.qr.email.link_label'), false)
        ->assertSee(__('time.clock_points.qr.email.link_whatsapp'), false)
        ->assertSee(__('common.qr.print'), false);

    $clockPoint = ClockPoint::query()->where('tenant_id', $tenant->id)->sole();
    $popup
        ->assertSee($clockPoint->emailPortalUrl(), false)
        ->assertSee('https://wa.me/?text='.rawurlencode($clockPoint->emailPortalUrl()), false);
});

it('toont checkmate-onboarding voor uitvoerders in plaats van facility-starter packs', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee(__('dashboard.checkmate.onboarding.workers_title'))
        ->assertDontSee(__('dashboard.starter_pack.offer_title'));
});

it('toont de Checkmate-instructievideo tussen de tegels en laatste activiteit, alleen in het Nederlands', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create(['locale' => 'nl']);

    $this->actingAs($admin)->get('/dashboard')
        ->assertOk()
        ->assertSee('video/checkmate_PWA.mp4', false)
        ->assertSee(__('dashboard.checkmate.pwa_video'), false)
        ->assertSee('target="_blank"', false)
        ->assertSee('wp-page-help-trigger', false)
        ->assertSeeInOrder([
            'wp-page-title',
            'video/checkmate_PWA.mp4',
            'class="wp-kpis"',
            'video/checkmate_PWA.mp4',
            __('dashboard.checkmate.recent.title'),
        ], false);

    $admin->update(['locale' => 'en']);

    $this->actingAs($admin->fresh())->get('/dashboard')
        ->assertOk()
        ->assertDontSee('video/checkmate_PWA.mp4', false);
});

it('houdt het facility-dashboard ongewijzigd voor niet-checkmate tenants', function () {
    $tenant = Tenant::factory()->create([
        'checkmate_mode' => false,
        'trial_ends_at' => now()->addDays(5),
        'has_time_module' => true,
    ]);
    $admin = User::factory()->admin()->for($tenant)->create();

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertViewHas('checkmate', null)
        ->assertDontSee(__('dashboard.checkmate.ssin.title'), false);
});

it('maakt een klant aan via het formulier op /klanten', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->call('openCreate')
        ->set('customerFormName', 'Kantoor Peeters')
        ->set('customerFormEmail', 'info@peeters.be')
        ->call('saveCustomer')
        ->assertHasNoErrors();

    $customer = Customer::where('tenant_id', $tenant->id)->sole();

    expect($customer->name)->toBe('Kantoor Peeters')
        ->and($customer->email)->toBe('info@peeters.be')
        ->and($customer->is_active)->toBeTrue();
});

it('werkt een bestaande klant bij via het formulier op /klanten', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    $customer = Customer::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Oude naam',
    ]);

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->call('openEdit', $customer->id)
        ->set('customerFormName', 'Nieuwe naam')
        ->set('customerFormPhone', '0470 12 34 56')
        ->call('saveCustomer')
        ->assertHasNoErrors();

    $fresh = $customer->fresh();

    expect($fresh->name)->toBe('Nieuwe naam')
        ->and($fresh->phone)->toBe('0470 12 34 56');
});

it('weigert een klant zonder naam via het formulier', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->call('openCreate')
        ->call('saveCustomer')
        ->assertHasErrors(['customerFormName' => 'required']);

    expect(Customer::where('tenant_id', $tenant->id)->count())->toBe(0);
});

it('bewerkt een werkadres met DDT via /klanten', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
        'street' => 'Kerkstraat',
        'postal_code' => '2000',
        'city' => 'Antwerpen',
    ]);

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->call('openLocationEdit', $location->id)
        ->assertSet('locationFormStreet', 'Kerkstraat')
        ->set('locationFormCity', 'Berchem')
        ->set('locationFormDdt', 'W123456789012')
        ->call('saveLocation')
        ->assertHasNoErrors();

    $fresh = $location->fresh();

    expect($fresh->city)->toBe('Berchem')
        ->and($fresh->contractual_relationship_reference)->toBe('W123456789012')
        ->and($fresh->customer_id)->toBe($customer->id);
});

it('maakt een werkadres met DDT aan via /klanten', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->call('openLocationCreate', $customer->id)
        ->assertSee('wpGoogleMapsUrlFor', false)
        ->set('locationFormStreet', 'Kerkstraat')
        ->set('locationFormPostalCode', '2000')
        ->set('locationFormCity', 'Antwerpen')
        ->set('locationFormDdt', 'W123456789012')
        ->call('saveLocation')
        ->assertHasNoErrors();

    $location = Location::where('tenant_id', $tenant->id)->sole();

    expect($location->customer_id)->toBe($customer->id)
        ->and($location->contractual_relationship_reference)->toBe('W123456789012');
});

it('weigert een ongeldige DDT op het werkadres-formulier', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();
    $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->call('openLocationCreate', $customer->id)
        ->set('locationFormStreet', 'Kerkstraat')
        ->set('locationFormPostalCode', '2000')
        ->set('locationFormCity', 'Antwerpen')
        ->set('locationFormDdt', 'te-kort')
        ->call('saveLocation')
        ->assertHasErrors(['contractual_relationship_reference' => 'regex']);

    expect(Location::where('tenant_id', $tenant->id)->count())->toBe(0);
});

it('vult werkadres-velden automatisch bij het plakken van een Google Maps-adres', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->call('applyLocationAddressPaste', 'Marktstraat 61, 8301 Knokke-Heist')
        ->assertSet('locationFormStreet', 'Marktstraat')
        ->assertSet('locationFormHouseNumber', '61')
        ->assertSet('locationFormPostalCode', '8301')
        ->assertSet('locationFormCity', 'Knokke-Heist');

    // Dezelfde plak-flow op de "Nieuwe locatie"-popup (gedeelde trait).
    $facilityTenant = Tenant::factory()->create(['checkmate_mode' => false]);
    $facilityAdmin = User::factory()->admin()->for($facilityTenant)->create();

    Livewire::actingAs($facilityAdmin)
        ->test(LocationsIndex::class)
        ->call('applyLocationAddressPaste', 'Marktstraat 61, 8301 Knokke-Heist')
        ->assertSet('locationFormStreet', 'Marktstraat')
        ->assertSet('locationFormHouseNumber', '61')
        ->assertSet('locationFormPostalCode', '8301')
        ->assertSet('locationFormCity', 'Knokke-Heist');
});

it('parst Google Maps-adresvarianten (land-suffix, bus, NL-postcode) en laat niet-adressen ongemoeid', function () {
    expect(GoogleMapsAddressLine::tryParse('Marktstraat 61, 8301 Knokke-Heist, België'))
        ->toMatchArray([
            'street' => 'Marktstraat',
            'house_number' => '61',
            'postal_code' => '8301',
            'city' => 'Knokke-Heist',
        ]);

    expect(GoogleMapsAddressLine::tryParse('Kerkstraat 12 bus 3, 2000 Antwerpen'))
        ->toMatchArray([
            'street' => 'Kerkstraat',
            'house_number' => '12 bus 3',
            'postal_code' => '2000',
            'city' => 'Antwerpen',
        ]);

    expect(GoogleMapsAddressLine::tryParse('Kalvermarkt 1, 2511 CB Den Haag'))
        ->toMatchArray([
            'street' => 'Kalvermarkt',
            'house_number' => '1',
            'postal_code' => '2511 CB',
            'city' => 'Den Haag',
        ]);

    expect(GoogleMapsAddressLine::tryParse('knokke-heist'))->toBeNull()
        ->and(GoogleMapsAddressLine::tryParse('51.336167, 3.236306'))->toBeNull()
        ->and(GoogleMapsAddressLine::tryParse(''))->toBeNull();
});

it('linkt onderaan de klantenpagina naar de instructievideo in een nieuw tabblad', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->assertSee(__('customers.video_button'))
        ->assertSee('video/nl/klant_toevoegen.mp4')
        ->assertSee('target="_blank"', false);
});

it('verbergt Facility-locatie-import op Locaties bij checkmate (klant-import dekt werkadressen)', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();

    Livewire::actingAs($admin)
        ->test(LocationsIndex::class)
        ->assertDontSee(__('locations.locations_csv.button'), false)
        ->assertDontSee('wire:click="openLocationsCsvImportModal"', false)
        ->call('openLocationsCsvImportModal')
        ->assertForbidden();
});

it('toont checkmate-importcopy met werkadressen i.p.v. facility-locaties', function () {
    $tenant = checkmateTenant();
    $admin = User::factory()->admin()->for($tenant)->create();

    Livewire::actingAs($admin)
        ->test(CustomersIndex::class)
        ->assertSee(__('customers.customers_csv.button'), false)
        ->call('openCustomersCsvImportModal')
        ->assertSee(__('customers.checkmate.customers_csv.hint'), false)
        ->assertDontSee(__('customers.customers_csv.hint'), false)
        ->assertSee(\App\Support\PageHelp::for('checkmate.customers')['actions'][2]['label'], false)
        ->assertDontSee('issues, units, documents', false);
});

it('gebruikt checkmate-fouttekst bij onvolledig werkadres in import', function () {
    $tenant = checkmateTenant();
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->for($tenant)->create();

    $file = \Illuminate\Http\UploadedFile::fake()->createWithContent(
        'customers.csv',
        "name,street\nBakkerij Peeters,Kerkstraat\n",
    );

    $result = app(\App\Actions\Customers\ImportCustomersAction::class)->handle(
        new \App\Data\Customers\ImportCustomersData(
            filePath: $file->getRealPath(),
            originalName: $file->getClientOriginalName(),
        ),
        (int) $tenant->id,
        (int) $admin->id,
    );

    expect($result['success'])->toBeFalse()
        ->and(implode(' ', $result['errors'] ?? []))->toContain(
            __('customers.checkmate.customers_csv.errors.incomplete_address')
        );
});
