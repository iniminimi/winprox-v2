<?php

use App\Actions\Retention\ArchiveDueMeasurementsAction;
use App\Actions\Retention\ArchiveTenantMeasurementsAction;
use App\Actions\Retention\PruneExpiredTimeArchivesAction;
use App\Enums\MeasurementArchiveMailKind;
use App\Enums\TenantTimeArchiveKind;
use App\Livewire\Dashboard;
use App\Livewire\Pages\Subscription;
use App\Mail\MeasurementArchiveMail;
use App\Models\AuditLog;
use App\Models\EsgIndicator;
use App\Models\EsgMeasurement;
use App\Models\Location;
use App\Models\SensePoint;
use App\Models\SenseReading;
use App\Models\Tenant;
use App\Models\TenantTimeArchive;
use App\Models\Unit;
use App\Models\UnitMeasureField;
use App\Models\UnitMeasurement;
use App\Models\User;
use App\Support\Tenancy;
use App\Support\Time\TimeArchiveCsv;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * @return array{tenant: Tenant, admin: User, unit: Unit, location: Location, point: SensePoint, field: UnitMeasureField, indicator: EsgIndicator}
 */
function measurementArchiveTenant(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => false]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id, 'locale' => 'nl']);
    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Crèche Zon']);
    $unit = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id, 'name' => 'Leefruimte']);
    $point = SensePoint::factory()->create(['tenant_id' => $tenant->id, 'unit_id' => $unit->id]);
    $field = UnitMeasureField::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Temperatuur koelkast']);
    $indicator = EsgIndicator::factory()->numeric()->create(['tenant_id' => $tenant->id, 'name' => 'Waterverbruik']);

    return compact('tenant', 'admin', 'unit', 'location', 'point', 'field', 'indicator');
}

function measurementSense(array $ctx, string $at, float $temperature = 21.5): SenseReading
{
    return SenseReading::factory()->create([
        'tenant_id' => $ctx['tenant']->id,
        'sense_point_id' => $ctx['point']->id,
        'temperature' => $temperature,
        'recorded_at' => Carbon::parse($at, 'Europe/Brussels'),
    ]);
}

function measurementUnit(array $ctx, string $at): UnitMeasurement
{
    return UnitMeasurement::factory()->create([
        'tenant_id' => $ctx['tenant']->id,
        'unit_id' => $ctx['unit']->id,
        'location_id' => $ctx['location']->id,
        'unit_measure_field_id' => $ctx['field']->id,
        'value_numeric' => 4,
        'recorded_at' => Carbon::parse($at, 'Europe/Brussels'),
    ]);
}

function measurementEsg(array $ctx, string $at, ?int $corrects = null): EsgMeasurement
{
    return EsgMeasurement::factory()->create([
        'tenant_id' => $ctx['tenant']->id,
        'unit_id' => $ctx['unit']->id,
        'location_id' => $ctx['location']->id,
        'task_id' => null,
        'esg_indicator_id' => $ctx['indicator']->id,
        'corrects_measurement_id' => $corrects,
        'recorded_at' => Carbon::parse($at, 'Europe/Brussels'),
    ]);
}

function measurementZipEntry(string $path, string $name): string
{
    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('local')->path($path)))->toBeTrue();
    $contents = $zip->getFromName($name);
    $zip->close();
    expect($contents)->not->toBeFalse();

    return (string) $contents;
}

function measurementArchiveAt(Tenant $tenant, string $at, bool $dryRun = false): array
{
    return app(ArchiveTenantMeasurementsAction::class)->handle($tenant, $dryRun, Carbon::parse($at, 'Europe/Brussels'));
}

it('zet een jaar na de eerste meting de eerste zes maanden in een zip en wist ze een maand later', function () {
    Storage::fake('local');
    $ctx = measurementArchiveTenant();
    seedTenantPastOnboarding($ctx['tenant']);

    $first = measurementSense($ctx, '2026-01-10 10:00:00', -2.5);
    $lastInBlock = measurementSense($ctx, '2026-07-09 23:00:00');
    $afterBlock = measurementSense($ctx, '2026-07-10 08:00:00');
    $oldUnit = measurementUnit($ctx, '2026-03-01 09:00:00');
    $newUnit = measurementUnit($ctx, '2026-09-01 09:00:00');
    $oldEsg = measurementEsg($ctx, '2026-02-01 09:00:00');
    $newEsg = measurementEsg($ctx, '2026-10-01 09:00:00');
    $correction = measurementEsg($ctx, '2026-10-02 09:00:00', (int) $oldEsg->id);

    $other = Tenant::factory()->create();
    $otherReading = SenseReading::factory()->create([
        'tenant_id' => $other->id,
        'sense_point_id' => SensePoint::factory()->create(['tenant_id' => $other->id])->id,
        'recorded_at' => Carbon::parse('2025-01-01 10:00:00', 'Europe/Brussels'),
    ]);

    expect(measurementArchiveAt($ctx['tenant'], '2027-01-09 23:00:00')['archived'])->toBe(0)
        ->and(TenantTimeArchive::query()->where('kind', TenantTimeArchiveKind::Measurements)->exists())->toBeFalse();

    expect(measurementArchiveAt($ctx['tenant'], '2027-01-10 03:30:00')['archived'])->toBe(1);

    $archive = TenantTimeArchive::query()->where('tenant_id', $ctx['tenant']->id)->where('kind', TenantTimeArchiveKind::Measurements)->first();
    expect($archive)->not->toBeNull()
        ->and($archive->period_key)->toBe('2026-01-10')
        ->and($archive->available_until->format('Y-m-d H:i'))->toBe('2027-02-10 00:00')
        ->and(SenseReading::query()->withoutGlobalScopes()->whereKey($first->id)->exists())->toBeTrue();

    $created = AuditLog::query()->withoutGlobalScopes()
        ->where('tenant_id', $ctx['tenant']->id)
        ->where('action', 'measurement_archive.created')
        ->first();
    expect($created)->not->toBeNull()
        ->and($created->user_id)->toBeNull()
        ->and((int) $created->model_id)->toBe((int) $archive->id)
        ->and($created->payload['period_key'] ?? null)->toBe('2026-01-10');

    $sense = TimeArchiveCsv::decode(measurementZipEntry($archive->path, 'sense.csv'));
    $senseIds = array_map(static fn (array $row): int => (int) $row[0], $sense);
    expect($senseIds)->toBe([(int) $first->id, (int) $lastInBlock->id])
        ->and($sense[0][1])->toBe('Crèche Zon')
        ->and($sense[0][2])->toBe('Leefruimte')
        ->and($sense[0][3])->toBe('2026-01-10 10:00')
        ->and($sense[0][4])->toBe('-2.5')
        ->and(measurementZipEntry($archive->path, 'unitmetingen.csv'))->toContain('Temperatuur koelkast')
        ->and(measurementZipEntry($archive->path, 'esg.csv'))->toContain('Waterverbruik')
        ->and(measurementZipEntry($archive->path, 'esg.csv'))->not->toContain('2026-10-01');

    expect(measurementArchiveAt($ctx['tenant'], '2027-01-20 03:30:00'))->toMatchArray(['archived' => 0, 'removed_files' => 0]);

    Carbon::setTestNow(Carbon::parse('2027-01-11 10:00:00', 'Europe/Brussels'));
    Livewire::actingAs($ctx['admin'])
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.measurement_archives.ready_title'))
        ->assertSee(__('dashboard.measurement_archives.ready_body', ['from' => '10-01-2026', 'to' => '09-07-2026', 'date' => '09-02-2027']))
        ->assertDontSee(__('dashboard.measurement_archives.expiring_title'));

    Livewire::actingAs($ctx['admin'])
        ->test(Subscription::class)
        ->assertSee(__('subscription.measurement_archives.label', ['from' => '10-01-2026', 'to' => '09-07-2026']))
        ->assertSee('09-02-2027');

    $this->actingAs($ctx['admin'])
        ->get(route('subscription.time-archives.download', $archive))
        ->assertOk()
        ->assertDownload('winprox-metingen-2026-01-10.zip');

    $employee = User::factory()->employee()->create(['tenant_id' => $ctx['tenant']->id]);
    $this->actingAs($employee)
        ->get(route('subscription.time-archives.download', $archive))
        ->assertForbidden();
    Livewire::actingAs($employee)
        ->test(Dashboard::class)
        ->assertDontSee(__('dashboard.measurement_archives.ready_title'));

    Carbon::setTestNow(Carbon::parse('2027-02-03 10:00:00', 'Europe/Brussels'));
    Livewire::actingAs($ctx['admin'])
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.measurement_archives.expiring_title'))
        ->assertSee(__('dashboard.measurement_archives.expiring_body', ['from' => '10-01-2026', 'to' => '09-07-2026', 'date' => '09-02-2027']));

    expect(measurementArchiveAt($ctx['tenant'], '2027-02-09 23:00:00')['deleted'])->toBe(['sense' => 0, 'unit' => 0, 'esg' => 0]);

    $result = measurementArchiveAt($ctx['tenant'], '2027-02-10 03:30:00');
    expect($result['deleted'])->toBe(['sense' => 2, 'unit' => 1, 'esg' => 1])
        ->and($result['removed_files'])->toBe(1)
        ->and($result['archived'])->toBe(0)
        ->and(Storage::disk('local')->exists($archive->path))->toBeFalse()
        ->and(TenantTimeArchive::query()->whereKey($archive->id)->exists())->toBeFalse()
        ->and(SenseReading::query()->withoutGlobalScopes()->whereKey($first->id)->exists())->toBeFalse()
        ->and(SenseReading::query()->withoutGlobalScopes()->whereKey($lastInBlock->id)->exists())->toBeFalse()
        ->and(SenseReading::query()->withoutGlobalScopes()->whereKey($afterBlock->id)->exists())->toBeTrue()
        ->and(UnitMeasurement::query()->withoutGlobalScopes()->whereKey($oldUnit->id)->exists())->toBeFalse()
        ->and(UnitMeasurement::query()->withoutGlobalScopes()->whereKey($newUnit->id)->exists())->toBeTrue()
        ->and(EsgMeasurement::query()->withoutGlobalScopes()->whereKey($oldEsg->id)->exists())->toBeFalse()
        ->and(EsgMeasurement::query()->withoutGlobalScopes()->whereKey($newEsg->id)->exists())->toBeTrue()
        ->and(EsgMeasurement::query()->withoutGlobalScopes()->whereKey($correction->id)->value('corrects_measurement_id'))->toBeNull()
        ->and(SenseReading::query()->withoutGlobalScopes()->whereKey($otherReading->id)->exists())->toBeTrue();

    $pruned = AuditLog::query()->withoutGlobalScopes()
        ->where('tenant_id', $ctx['tenant']->id)
        ->where('action', 'measurement_archive.pruned')
        ->first();
    expect($pruned)->not->toBeNull()
        ->and($pruned->user_id)->toBeNull()
        ->and($pruned->payload['deleted'] ?? null)->toBe(['sense' => 2, 'unit' => 1, 'esg' => 1]);

    Carbon::setTestNow(Carbon::parse('2027-02-10 10:00:00', 'Europe/Brussels'));
    Livewire::actingAs($ctx['admin'])
        ->test(Dashboard::class)
        ->assertDontSee(__('dashboard.measurement_archives.expiring_title'));

    expect(measurementArchiveAt($ctx['tenant'], '2027-07-09 23:00:00')['archived'])->toBe(0)
        ->and(measurementArchiveAt($ctx['tenant'], '2027-07-10 03:30:00')['archived'])->toBe(1)
        ->and(TenantTimeArchive::query()->where('kind', TenantTimeArchiveKind::Measurements)->value('period_key'))->toBe('2026-07-10');
});

it('geeft een late zip nog een volle maand', function () {
    Storage::fake('local');
    $ctx = measurementArchiveTenant();
    measurementSense($ctx, '2026-01-10 10:00:00');

    measurementArchiveAt($ctx['tenant'], '2027-03-05 03:30:00');

    $archive = TenantTimeArchive::query()->where('kind', TenantTimeArchiveKind::Measurements)->first();
    expect($archive->available_until->format('Y-m-d'))->toBe('2027-04-05');
});

it('wist niets bij een proefrun', function () {
    Storage::fake('local');
    $ctx = measurementArchiveTenant();
    $reading = measurementSense($ctx, '2026-01-10 10:00:00');

    expect(measurementArchiveAt($ctx['tenant'], '2027-01-10 03:30:00', true)['archived'])->toBe(1)
        ->and(TenantTimeArchive::query()->where('kind', TenantTimeArchiveKind::Measurements)->exists())->toBeFalse();

    measurementArchiveAt($ctx['tenant'], '2027-01-10 03:30:00');
    $result = measurementArchiveAt($ctx['tenant'], '2027-02-10 03:30:00', true);

    expect($result['deleted']['sense'])->toBe(1)
        ->and(SenseReading::query()->withoutGlobalScopes()->whereKey($reading->id)->exists())->toBeTrue()
        ->and(TenantTimeArchive::query()->where('kind', TenantTimeArchiveKind::Measurements)->exists())->toBeTrue();
});

it('laat een verlopen metingen-zip staan voor de gewone opkuis, zodat de metingen eerst weg zijn', function () {
    Storage::fake('local');
    $ctx = measurementArchiveTenant();
    $reading = measurementSense($ctx, '2026-01-10 10:00:00');
    measurementArchiveAt($ctx['tenant'], '2027-01-10 03:30:00');

    app(PruneExpiredTimeArchivesAction::class)->handle(false, Carbon::parse('2027-02-11 03:30:00', 'Europe/Brussels'));
    expect(TenantTimeArchive::query()->where('kind', TenantTimeArchiveKind::Measurements)->exists())->toBeTrue();

    Tenancy::forget();
    $stats = app(ArchiveDueMeasurementsAction::class)->handle(false, Carbon::parse('2027-02-11 03:30:00', 'Europe/Brussels'));
    expect($stats['errors'])->toBe(0)
        ->and($stats['deleted'])->toBe(1)
        ->and(SenseReading::query()->withoutGlobalScopes()->whereKey($reading->id)->exists())->toBeFalse()
        ->and(TenantTimeArchive::query()->withoutGlobalScopes()->where('kind', TenantTimeArchiveKind::Measurements)->exists())->toBeFalse();
});

it('toont de metingen-zip ook aan een Checkmate-klant, op het beginscherm en op Abonnement', function () {
    Storage::fake('local');
    $ctx = measurementArchiveTenant();
    $ctx['tenant']->forceFill(['checkmate_mode' => true])->save();
    seedTenantPastOnboarding($ctx['tenant']);
    measurementSense($ctx, '2026-01-10 10:00:00');

    expect(measurementArchiveAt($ctx['tenant'], '2027-01-10 03:30:00')['archived'])->toBe(1);

    Carbon::setTestNow(Carbon::parse('2027-01-11 10:00:00', 'Europe/Brussels'));
    Livewire::actingAs($ctx['admin'])
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.measurement_archives.ready_title'));

    Livewire::actingAs($ctx['admin'])
        ->test(Subscription::class)
        ->assertSee(__('subscription.measurement_archives.label', ['from' => '10-01-2026', 'to' => '09-07-2026']));
});

function measurementDueAt(string $at, bool $dryRun = false): array
{
    return app(ArchiveDueMeasurementsAction::class)->handle($dryRun, Carbon::parse($at, 'Europe/Brussels'));
}

it('mailt de beheerders en de superuser één keer als de zip klaarstaat en één keer de laatste week', function () {
    Storage::fake('local');
    Mail::fake();
    $ctx = measurementArchiveTenant();
    measurementSense($ctx, '2026-01-10 10:00:00');
    $secondAdmin = User::factory()->admin()->create(['tenant_id' => $ctx['tenant']->id, 'locale' => 'fr']);
    $employee = User::factory()->employee()->create(['tenant_id' => $ctx['tenant']->id]);
    $superuser = User::factory()->superuser()->create(['locale' => 'en']);
    $other = Tenant::factory()->create();
    $otherAdmin = User::factory()->admin()->create(['tenant_id' => $other->id]);

    expect(measurementDueAt('2027-01-10 03:30:00', true)['mailed'])->toBe(0);
    Mail::assertNothingSent();

    expect(measurementDueAt('2027-01-10 03:30:00')['mailed'])->toBe(3);
    Mail::assertSentCount(3);
    foreach ([$ctx['admin'], $secondAdmin, $superuser] as $user) {
        Mail::assertSent(MeasurementArchiveMail::class, fn (MeasurementArchiveMail $mail): bool => $mail->hasTo($user->email)
            && $mail->kind === MeasurementArchiveMailKind::Ready
            && $mail->periodFrom === '10-01-2026'
            && $mail->periodTo === '09-07-2026'
            && $mail->lastDay === '09-02-2027');
    }
    foreach ([$employee, $otherAdmin] as $user) {
        Mail::assertNotSent(MeasurementArchiveMail::class, fn (MeasurementArchiveMail $mail): bool => $mail->hasTo($user->email));
    }

    $archive = TenantTimeArchive::query()->where('kind', TenantTimeArchiveKind::Measurements)->first();
    expect($archive->ready_mailed_at)->not->toBeNull()
        ->and($archive->warning_mailed_at)->toBeNull();

    $mail = new MeasurementArchiveMail($superuser, MeasurementArchiveMailKind::Ready, (string) $ctx['tenant']->name, '10-01-2026', '09-07-2026', '09-02-2027');
    $mail->assertHasSubject(__('mail.measurement_archive.ready_subject', ['tenant' => $ctx['tenant']->name], 'en'));
    $mail->assertSeeInHtml(route('platform.tenants'));
    $adminMail = new MeasurementArchiveMail($ctx['admin'], MeasurementArchiveMailKind::Ready, (string) $ctx['tenant']->name, '10-01-2026', '09-07-2026', '09-02-2027');
    $adminMail->assertSeeInHtml(route('subscription.index'));
    $adminMail->assertSeeInHtml('09-02-2027');

    measurementDueAt('2027-01-20 03:30:00');
    Mail::assertSentCount(3);

    measurementDueAt('2027-02-02 03:30:00');
    Mail::assertSentCount(3);

    expect(measurementDueAt('2027-02-03 03:30:00')['mailed'])->toBe(3);
    Mail::assertSentCount(6);
    Mail::assertSent(MeasurementArchiveMail::class, fn (MeasurementArchiveMail $mail): bool => $mail->hasTo($superuser->email)
        && $mail->kind === MeasurementArchiveMailKind::Warning);
    expect($archive->fresh()->warning_mailed_at)->not->toBeNull();

    measurementDueAt('2027-02-05 03:30:00');
    Mail::assertSentCount(6);

    expect(AuditLog::query()->withoutGlobalScopes()->where('tenant_id', $ctx['tenant']->id)->where('action', 'measurement_archive.mailed')->count())->toBe(2);
});

it('laat een mislukte mail het maken en wissen van de zip niet tegenhouden en probeert opnieuw', function () {
    Storage::fake('local');
    $ctx = measurementArchiveTenant();
    $first = measurementSense($ctx, '2026-01-10 10:00:00');
    Mail::shouldReceive('to')->andThrow(new RuntimeException('smtp down'));

    $stats = measurementDueAt('2027-01-10 03:30:00');
    $archive = TenantTimeArchive::query()->where('kind', TenantTimeArchiveKind::Measurements)->first();
    expect($stats['archived'])->toBe(1)
        ->and($stats['mailed'])->toBe(0)
        ->and($archive)->not->toBeNull()
        ->and($archive->ready_mailed_at)->toBeNull();

    $stats = measurementDueAt('2027-02-10 03:30:00');
    expect($stats['deleted'])->toBe(1)
        ->and(SenseReading::query()->withoutGlobalScopes()->whereKey($first->id)->exists())->toBeFalse()
        ->and(TenantTimeArchive::query()->whereKey($archive->id)->exists())->toBeFalse();
});
