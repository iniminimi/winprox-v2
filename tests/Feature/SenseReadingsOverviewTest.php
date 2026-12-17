<?php

declare(strict_types=1);

use App\Actions\Sense\BuildSenseReadingsOverviewAction;
use App\Actions\Sense\CreateSensePointAction;
use App\Enums\SenseAttentionDirection;
use App\Enums\SenseLimitStatus;
use App\Enums\SenseMetric;
use App\Models\Location;
use App\Models\SensePoint;
use App\Models\SenseReading;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;

afterEach(fn () => Tenancy::forget());

/**
 * @return array{tenant: Tenant, admin: User, unit: Unit, point: SensePoint}
 */
function senseOverviewRoom(): array
{
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);

    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Babylokaal',
    ]);
    linkUnitScreen($unit);

    $point = app(CreateSensePointAction::class)->handle((int) $unit->id, (int) $tenant->id, (int) $admin->id)['point'];
    $point->forceFill([
        'temperature_low' => 20,
        'temperature_high' => 24,
        'humidity_low' => 40,
        'humidity_high' => 60,
        'co2_high' => 900,
        'voc_high' => 150,
    ])->save();

    return ['tenant' => $tenant, 'admin' => $admin, 'unit' => $unit, 'point' => $point->refresh()];
}

function senseOverviewReading(SensePoint $point, string $at, int $co2 = 600, int $voc = 50, float $temperature = 22, float $humidity = 50): void
{
    SenseReading::query()->create([
        'tenant_id' => $point->tenant_id,
        'sense_point_id' => $point->id,
        'temperature' => $temperature,
        'humidity' => $humidity,
        'co2' => $co2,
        'voc' => $voc,
        'recorded_at' => CarbonImmutable::parse($at, config('app.timezone')),
    ]);
}

/** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
function senseOverviewDay(string $day): array
{
    $start = CarbonImmutable::parse($day, config('app.timezone'))->startOfDay();

    return [$start, $start->endOfDay()];
}

it('vat de metingen van een dag samen per meetwaarde', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', config('app.timezone')));
    ['tenant' => $tenant, 'point' => $point] = senseOverviewRoom();

    senseOverviewReading($point, '2026-12-09 10:00:00', co2: 700);
    senseOverviewReading($point, '2026-12-09 10:05:00', co2: 850);
    senseOverviewReading($point, '2026-12-09 10:10:00', co2: 1000);
    senseOverviewReading($point, '2026-12-09 10:15:00', co2: 1100);
    senseOverviewReading($point, '2026-12-09 10:20:00', co2: 600);

    [$from, $until] = senseOverviewDay('2026-12-09');
    $overview = app(BuildSenseReadingsOverviewAction::class)->handle((int) $tenant->id, (int) $point->id, $from, $until);

    expect($overview->readings)->toBe(5);

    $co2 = $overview->summary(SenseMetric::Co2);
    expect($co2->latest)->toBe(600.0)
        ->and($co2->min)->toBe(600.0)
        ->and($co2->max)->toBe(1100.0)
        ->and($co2->withinPercent)->toBe(60.0)
        ->and($co2->status)->toBe(SenseLimitStatus::Within)
        ->and($co2->series)->toHaveCount(24)
        // Laatste 24 uur per uur tot de laatste meting (10:20): het laatste uur is 10:00–11:00.
        ->and($co2->series[23])->toBe(850.0)
        ->and($co2->series[0])->toBeNull();

    expect($overview->summary(SenseMetric::Temperature)->withinPercent)->toBe(100.0);

    // Per kwartier: 10:00–10:15 = (700 + 850 + 1000) / 3, 10:15–10:30 = (1100 + 600) / 2.
    expect($overview->course->bucketMinutes)->toBe(15)
        ->and($overview->course->day->toDateString())->toBe('2026-12-09')
        ->and($overview->course->points)->toHaveCount(96)
        ->and($overview->course->points[0]['value'])->toBeNull()
        ->and($overview->course->points[40]['value'])->toBe(850.0)
        ->and($overview->course->points[41]['value'])->toBe(850.0)
        ->and($overview->course->points[40]['at']->format('H:i'))->toBe('10:00')
        ->and($overview->course->high)->toBe(900.0)
        ->and($overview->course->peakValue)->toBe(1100.0)
        ->and($overview->course->peakAt->format('H:i'))->toBe('10:15');

    // De warmtekaart toont altijd de temperatuur. 9 december 2026 is een woensdag (3), uur 10: 22 °C = normaal.
    $wednesday = collect($overview->heatmap->rows)->firstWhere('weekday', 3);
    $cell = collect($wednesday['cells'])->firstWhere('hour', 10);
    expect($overview->heatmap->metric)->toBe(SenseMetric::Temperature)
        ->and($cell['value'])->toBe(22.0)
        ->and($cell['status'])->toBe(SenseLimitStatus::Within);

    expect($overview->deviations)->toHaveCount(1);
    $deviation = $overview->deviations[0];
    expect($deviation->metric)->toBe(SenseMetric::Co2)
        ->and($deviation->direction)->toBe(SenseAttentionDirection::Above)
        ->and($deviation->startedAt->format('H:i'))->toBe('10:10')
        ->and($deviation->endedAt->format('H:i'))->toBe('10:15')
        ->and($deviation->durationMinutes)->toBe(5)
        ->and($deviation->extreme)->toBe(1100.0)
        ->and($deviation->limit)->toBe(900.0)
        ->and($deviation->readings)->toBe(2);
});

it('zet let op vanaf 90 % van de bovengrens en binnen 10 % van de band', function () {
    ['point' => $point] = senseOverviewRoom();
    $action = app(BuildSenseReadingsOverviewAction::class);

    expect($action->status(SenseMetric::Co2, 809, $point))->toBe(SenseLimitStatus::Within)
        ->and($action->status(SenseMetric::Co2, 810, $point))->toBe(SenseLimitStatus::Warning)
        ->and($action->status(SenseMetric::Co2, 900, $point))->toBe(SenseLimitStatus::Warning)
        ->and($action->status(SenseMetric::Co2, 901, $point))->toBe(SenseLimitStatus::Outside)
        ->and($action->status(SenseMetric::Voc, 135, $point))->toBe(SenseLimitStatus::Warning)
        ->and($action->status(SenseMetric::Temperature, 22.0, $point))->toBe(SenseLimitStatus::Within)
        ->and($action->status(SenseMetric::Temperature, 20.3, $point))->toBe(SenseLimitStatus::LowWarning)
        ->and($action->status(SenseMetric::Temperature, 23.7, $point))->toBe(SenseLimitStatus::Warning)
        ->and($action->status(SenseMetric::Temperature, 19.9, $point))->toBe(SenseLimitStatus::Below)
        ->and($action->status(SenseMetric::Humidity, 39.0, $point))->toBe(SenseLimitStatus::Below)
        ->and($action->status(SenseMetric::Humidity, 61.0, $point))->toBe(SenseLimitStatus::Outside);
});

it('splitst afwijkingen bij een meting binnen de grens en toont de nieuwste eerst', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', config('app.timezone')));
    ['tenant' => $tenant, 'point' => $point] = senseOverviewRoom();

    senseOverviewReading($point, '2026-12-09 09:00:00', co2: 1000);
    senseOverviewReading($point, '2026-12-09 09:05:00', co2: 700);
    senseOverviewReading($point, '2026-12-09 09:10:00', co2: 950);
    senseOverviewReading($point, '2026-12-09 09:15:00', co2: 990, temperature: 19.0);

    [$from, $until] = senseOverviewDay('2026-12-09');
    $deviations = app(BuildSenseReadingsOverviewAction::class)
        ->handle((int) $tenant->id, (int) $point->id, $from, $until)
        ->deviations;

    expect($deviations)->toHaveCount(3);
    expect($deviations[0]->endedAt->format('H:i'))->toBe('09:15');
    $co2 = array_values(array_filter($deviations, fn ($deviation) => $deviation->metric === SenseMetric::Co2));
    expect($co2)->toHaveCount(2)
        ->and($co2[0]->startedAt->format('H:i'))->toBe('09:10')
        ->and($co2[0]->extreme)->toBe(990.0)
        ->and($co2[1]->startedAt->format('H:i'))->toBe('09:00');
    $temperature = array_values(array_filter($deviations, fn ($deviation) => $deviation->metric === SenseMetric::Temperature));
    expect($temperature[0]->direction)->toBe(SenseAttentionDirection::Below)
        ->and($temperature[0]->limit)->toBe(20.0);
});

it('telt VOC pas als afwijking na een half uur boven de grens', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', config('app.timezone')));
    ['tenant' => $tenant, 'point' => $point] = senseOverviewRoom();

    foreach (['10:00', '10:10', '10:20'] as $time) {
        senseOverviewReading($point, '2026-12-09 '.$time.':00', voc: 200);
    }
    senseOverviewReading($point, '2026-12-09 10:30:00', voc: 100);
    foreach (['11:00', '11:05', '11:10', '11:15', '11:20', '11:25', '11:30', '11:35'] as $time) {
        senseOverviewReading($point, '2026-12-09 '.$time.':00', voc: 220);
    }
    senseOverviewReading($point, '2026-12-09 11:40:00', voc: 100);
    senseOverviewReading($point, '2026-12-09 12:00:00', voc: 250);

    [$from, $until] = senseOverviewDay('2026-12-09');
    $overview = app(BuildSenseReadingsOverviewAction::class)->handle((int) $tenant->id, (int) $point->id, $from, $until, SenseMetric::Voc);

    expect($overview->deviations)->toHaveCount(1)
        ->and($overview->deviations[0]->metric)->toBe(SenseMetric::Voc)
        ->and($overview->deviations[0]->startedAt->format('H:i'))->toBe('11:00')
        ->and($overview->deviations[0]->durationMinutes)->toBe(35)
        ->and($overview->deviations[0]->extreme)->toBe(220.0);

    // De laatste VOC-meting (250) is nog geen half uur hoog: let op, niet buiten.
    expect($overview->summary(SenseMetric::Voc)->status)->toBe(SenseLimitStatus::Warning)
        ->and($overview->course->metric)->toBe(SenseMetric::Voc);
});

it('kijkt alleen naar de eigen organisatie', function () {
    ['point' => $point] = senseOverviewRoom();
    senseOverviewReading($point, '2026-12-09 10:00:00');
    Tenancy::forget();

    $other = Tenant::factory()->create();
    [$from, $until] = senseOverviewDay('2026-12-09');

    app(BuildSenseReadingsOverviewAction::class)->handle((int) $other->id, (int) $point->id, $from, $until);
})->throws(ModelNotFoundException::class);

it('toont het overzicht op de pagina Metingen', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', config('app.timezone')));
    ['admin' => $admin, 'unit' => $unit, 'point' => $point] = senseOverviewRoom();
    senseOverviewReading($point, '2026-12-09 10:00:00', co2: 1000);
    senseOverviewReading($point, '2026-12-09 10:05:00', co2: 600);

    $this->actingAs($admin)
        ->get(route('screens.sense', ['unit' => $unit, 'from' => '2026-12-09', 'until' => '2026-12-09']))
        ->assertOk()
        ->assertSee('Tijd binnen de limieten')
        ->assertSee('Recente afwijkingen')
        ->assertSee('CO₂ – verloop doorheen de dag')
        ->assertSee('Grens (900 ppm)')
        ->assertSee('Toon alle')
        ->assertSee('Wo 09/12 – 10:00')
        ->assertSee('&lt; 5 min', false)
        ->assertSee('1.000 ppm')
        ->assertSee('Alle metingen')
        ->assertSee('wp-sense-course__limit', false)
        ->assertSee('wp-sense-course__card', false)
        ->assertSee('Temperatuur – warmtekaart')
        ->assertSee('wp-sense-level--ok', false);
});

it('kleurt te koud blauw en te warm rood, te droog oranje en te vochtig blauw', function () {
    expect(SenseLimitStatus::Below->tone(SenseMetric::Temperature))->toBe('cold')
        ->and(SenseLimitStatus::LowWarning->tone(SenseMetric::Temperature))->toBe('cool')
        ->and(SenseLimitStatus::Warning->tone(SenseMetric::Temperature))->toBe('warm')
        ->and(SenseLimitStatus::Outside->tone(SenseMetric::Temperature))->toBe('hot')
        ->and(SenseLimitStatus::Below->tone(SenseMetric::Humidity))->toBe('dry')
        ->and(SenseLimitStatus::Outside->tone(SenseMetric::Humidity))->toBe('cold')
        ->and(SenseLimitStatus::Outside->tone(SenseMetric::Co2))->toBe('hot')
        ->and(SenseLimitStatus::Below->pillVariant(SenseMetric::Temperature))->toBe('wp-pill--cold')
        ->and(SenseLimitStatus::scaleFor(SenseMetric::Co2))->toHaveCount(3)
        ->and(__(SenseLimitStatus::Below->labelKey(SenseMetric::Temperature), [], 'nl'))->toBe('Te koud');
});

it('geeft het overzicht via de API met de juiste sleutel', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', config('app.timezone')));
    ['admin' => $admin, 'point' => $point] = senseOverviewRoom();
    senseOverviewReading($point, '2026-12-09 10:00:00', co2: 1000);
    senseOverviewReading($point, '2026-12-09 10:05:00', co2: 600);
    Tenancy::forget();

    $url = route('api.v1.sense.overview', ['sensePoint' => $point->id, 'from' => '2026-12-09', 'until' => '2026-12-09', 'metric' => 'humidity']);
    $token = $admin->createToken('test', ['sense:read'])->plainTextToken;

    $this->withToken($token)
        ->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.sense_point_id', $point->id)
        ->assertJsonPath('data.readings', 2)
        ->assertJsonPath('data.course.metric', 'humidity')
        ->assertJsonPath('data.metrics.2.metric', 'co2')
        ->assertJsonPath('data.metrics.2.within_percent', 50)
        ->assertJsonPath('data.deviations.0.metric', 'co2');

    $this->withToken($token)
        ->getJson(route('api.v1.sense.overview', ['sensePoint' => $point->id, 'from' => '2026-11-01', 'until' => '2026-12-09']))
        ->assertStatus(422);

    $other = $admin->createToken('other', ['locations:read'])->plainTextToken;
    $this->app['auth']->forgetGuards();
    $this->withToken($other)->getJson($url)->assertForbidden();
});

it('weigert het overzicht van een andere organisatie via de API', function () {
    ['point' => $point] = senseOverviewRoom();
    Tenancy::forget();

    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $token = $admin->createToken('test', ['sense:read'])->plainTextToken;

    $this->withToken($token)
        ->getJson(route('api.v1.sense.overview', ['sensePoint' => $point->id, 'from' => '2026-12-09', 'until' => '2026-12-09']))
        ->assertNotFound();
});

it('kiest een dag van een langere periode voor het verloop en zet de lijst op alarmen', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 12:00:00', config('app.timezone')));
    ['tenant' => $tenant, 'admin' => $admin, 'unit' => $unit, 'point' => $point] = senseOverviewRoom();
    senseOverviewReading($point, '2026-12-03 09:00:00', co2: 1200);
    senseOverviewReading($point, '2026-12-08 14:00:00', co2: 700);
    senseOverviewReading($point, '2026-12-08 14:05:00', co2: 750);

    $overview = app(BuildSenseReadingsOverviewAction::class)->handle(
        (int) $tenant->id,
        (int) $point->id,
        CarbonImmutable::parse('2026-12-03', config('app.timezone'))->startOfDay(),
        CarbonImmutable::parse('2026-12-09', config('app.timezone'))->endOfDay(),
    );

    // Het verloop toont de dag van de laatste meting; de piek van 3 december hoort er niet bij.
    expect($overview->course->day->toDateString())->toBe('2026-12-08')
        ->and($overview->course->peakValue)->toBe(750.0)
        ->and($overview->summary(SenseMetric::Co2)->max)->toBe(1200.0);

    \Livewire\Livewire::actingAs($admin)
        ->withQueryParams(['from' => '2026-12-03', 'until' => '2026-12-09'])
        ->test(\App\Livewire\Sense\Readings::class, ['unit' => $unit])
        ->call('showAlarms')
        ->assertSet('alarmsOnly', true);
});
