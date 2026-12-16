<?php

declare(strict_types=1);

use App\Actions\Time\CreateClockPointAction;
use App\Livewire\Public\TimePortal;
use App\Livewire\Time\ClockPointsIndex;
use App\Models\AuditLog;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\UnitAlbumPhoto;
use App\Models\User;
use App\Models\Worker;
use App\Support\Portal\WorkerVerification;
use App\Support\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/**
 * @return array{0: Tenant, 1: ClockPoint, 2: Unit, 3: Worker}
 */
function clockPointAlbumContext(array $tenantAttrs = [], array $clockPointAttrs = []): array
{
    Storage::fake('local');
    $tenant = Tenant::factory()->create(['has_time_module' => true, 'photo_album_enabled' => true, ...$tenantAttrs]);
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id, 'name' => 'Vlinderklas']);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'unit_id' => $unit->id,
        'name' => 'Prikklok Vlinderklas',
        'qr_token' => 'album-clock-'.$tenant->id,
        ...$clockPointAttrs,
    ]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);

    return [$tenant, $clockPoint, $unit, $worker];
}

function signInAlbumWorker(ClockPoint $clockPoint): mixed
{
    return Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon');
}

it('zet albumfoto\'s standaard aan op een nieuwe Clock Point', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);

    $clockPoint = app(CreateClockPointAction::class)->handle($tenant, ['name' => 'Prikklok'], null);

    expect($clockPoint->album_photos_enabled)->toBeTrue()
        ->and(ClockPoint::factory()->create(['tenant_id' => $tenant->id])->fresh()->album_photos_enabled)->toBeTrue();
});

it('opent de PWA-start voor een aangemelde uitvoerder die niet is ingeklokt', function () {
    [$tenant, $clockPoint, , $worker] = clockPointAlbumContext();
    $token = str_repeat('b', 40);
    $clockPoint->forceFill(['qr_token' => $token])->save();
    $worker->load('team');
    $ua = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';

    $this->withHeader('User-Agent', $ua)
        ->withSession([
            WorkerVerification::sessionKey((int) $worker->team->id) => [
                'worker_id' => $worker->id,
                'verified_at' => now()->toIso8601String(),
            ],
        ])
        ->get(route('public.time-portal.home', $tenant->id))
        ->assertRedirect(route('public.time-portal.cp', $token));

    $this->withHeader('User-Agent', $ua)
        ->withSession([
            WorkerVerification::sessionKey((int) $worker->team->id) => [
                'worker_id' => $worker->id,
                'verified_at' => now()->toIso8601String(),
            ],
        ])
        ->get(route('public.time-portal.cp', $token))
        ->assertOk()
        ->assertDontSee(__('error.404.title'));
});

it('laat na scan van een Clock Point foto\'s nemen voor het album van het lokaal', function () {
    [, $clockPoint, $unit, $worker] = clockPointAlbumContext();

    $portal = signInAlbumWorker($clockPoint)
        ->assertDontSeeHtml('wire:click="openAlbum"')
        ->call('clockIn')
        ->assertSeeHtml('wire:click="openAlbum"')
        ->call('openAlbum')
        ->assertSet('albumOpen', true)
        ->assertSee(__('portal.album.subtitle_clock_point'), false)
        ->assertSee('Vlinderklas', false)
        ->set('albumPhotos', [UploadedFile::fake()->image('klas.jpg', 200, 150)])
        ->call('saveAlbumPhotos')
        ->assertHasNoErrors();

    $photo = UnitAlbumPhoto::query()->sole();
    expect((int) $photo->unit_id)->toBe((int) $unit->id)
        ->and((int) $photo->worker_id)->toBe((int) $worker->id);

    $portal->call('deleteAlbumPhoto', $photo->id)->assertHasNoErrors();
    expect(UnitAlbumPhoto::query()->count())->toBe(0);
});

it('toont het album van de klok waar ze inklokte, ook op de pagina van een andere Clock Point', function () {
    [$tenant, $clockPoint, $unit, $worker] = clockPointAlbumContext();
    // Zoals het icoon op het startscherm: dat opent de eerste Clock Point, zonder unit.
    $home = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => null,
        'unit_id' => null,
        'name' => 'Startscherm',
        'qr_token' => 'album-home-'.$tenant->id,
    ]);

    signInAlbumWorker($clockPoint)->call('clockIn');

    signInAlbumWorker($home)
        ->assertSeeHtml('wire:click="openAlbum"')
        ->call('openAlbum')
        ->assertSet('albumOpen', true)
        ->set('albumPhotos', [UploadedFile::fake()->image('klas.jpg', 200, 150)])
        ->call('saveAlbumPhotos')
        ->assertHasNoErrors();

    expect((int) UnitAlbumPhoto::query()->sole()->unit_id)->toBe((int) $unit->id);
});

it('toont geen albumknop als de instelling uit staat', function () {
    [, $clockPoint] = clockPointAlbumContext(clockPointAttrs: ['album_photos_enabled' => false]);

    signInAlbumWorker($clockPoint)
        ->assertDontSeeHtml('wire:click="openAlbum"')
        ->call('openAlbum')
        ->assertSet('albumOpen', false);
});

it('toont geen albumknop zonder lokaal op de Clock Point', function () {
    [, $clockPoint] = clockPointAlbumContext(clockPointAttrs: ['unit_id' => null]);

    signInAlbumWorker($clockPoint)
        ->assertDontSeeHtml('wire:click="openAlbum"');
});

it('toont geen albumknop als het fotoalbum op tenantniveau uit staat', function () {
    [, $clockPoint] = clockPointAlbumContext(['photo_album_enabled' => false]);

    signInAlbumWorker($clockPoint)
        ->assertDontSeeHtml('wire:click="openAlbum"');
});

it('laat een uitvoerder zonder toegang tot de locatie niet uploaden', function () {
    [$tenant, $clockPoint, , $worker] = clockPointAlbumContext();
    $elsewhere = Location::factory()->create(['tenant_id' => $tenant->id]);
    $worker->locations()->sync([$elsewhere->id]);

    signInAlbumWorker($clockPoint)
        ->assertDontSeeHtml('wire:click="openAlbum"')
        ->set('albumPhotos', [UploadedFile::fake()->image('klas.jpg', 200, 150)])
        ->call('saveAlbumPhotos');

    expect(UnitAlbumPhoto::query()->count())->toBe(0);
});

it('bewaart de instelling op de Clock Point en logt ze in de audit', function () {
    [$tenant, $clockPoint] = clockPointAlbumContext();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->call('openEdit', $clockPoint->id)
        ->assertSet('albumPhotosEnabled', true)
        ->assertSee(__('time.clock_points.fields.album_photos'), false)
        ->set('albumPhotosEnabled', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($clockPoint->fresh()->album_photos_enabled)->toBeFalse();

    $log = AuditLog::query()
        ->where('tenant_id', $tenant->id)
        ->where('action', 'clock_point.updated')
        ->where('model_id', $clockPoint->id)
        ->latest('id')
        ->first();
    expect($log)->not->toBeNull()
        ->and($log->payload['album_photos_enabled'] ?? null)->toBeFalse();
});
