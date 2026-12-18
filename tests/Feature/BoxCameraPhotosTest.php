<?php

declare(strict_types=1);

use App\Actions\Retention\PruneCameraPhotosAction;
use App\Livewire\Cameras\BoxPhotos;
use App\Models\AuditLog;
use App\Models\Camera;
use App\Models\CameraPhoto;
use App\Models\ClockPoint;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

afterEach(function () {
    Tenancy::forget();
    @unlink((string) config('camera.photo_key_path'));
});

beforeEach(function () {
    Storage::fake('local');
    config(['camera.photo_key_path' => storage_path('framework/testing/camera-photo-key-'.getmypid().'.pem')]);
});

/** Versleutelt zoals de camera: tijdelijke P-256-sleutel, ECDH met de server, AES-256-GCM. */
function boxCameraSeal(string $jpeg, string $serverPublicB64): string
{
    $eph = cameraKeypair();
    $server = \App\Support\Cameras\CameraPublicKey::fromBase64($serverPublicB64)->openssl();
    $shared = openssl_pkey_derive($server, $eph['private'], 32);
    $key = hash('sha256', $shared.'wpx-photo-v1', true);
    $iv = random_bytes(12);
    $ct = openssl_encrypt($jpeg, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'WPX1', 16);

    return 'WPX1'.base64_decode($eph['public']).$iv.$tag.$ct;
}

/** Klokscherm met een ingeschreven camera in de doos; geeft punt, camerasleutel en fotosleutel terug. */
function enrolledBoxCamera(): array
{
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    Tenancy::forget();
    $pair = cameraKeypair();

    $ticket = test()->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $pair['public'],
    ], ['X-WinProx-Clock-Key' => $token])->json('ticket');
    $data = test()->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $pair['public'],
        'signature' => cameraSign($pair, 'winprox-enroll:'.$ticket),
    ])->assertOk()->json('data');

    return [$point, $data['camera_key'], $data['photo_key']];
}

it('bewaart de foto\'s van de camera in de doos versleuteld en laat alleen een beheerder ze bekijken', function () {
    [$point, $cameraKey, $photoKey] = enrolledBoxCamera();
    $admin = User::factory()->admin()->create(['tenant_id' => $point->tenant_id]);
    $jpeg = "\xFF\xD8\xFF\xE0".random_bytes(64)."\xFF\xD9";
    $headers = ['X-WinProx-Camera-Key' => $cameraKey];

    $point->update(['display_on_from' => '06:30', 'display_on_until' => '18:30']);
    $status = $this->getJson(route('api.v1.cameras.status'), $headers)->assertOk()->json('data');
    expect($status['photo_key'])->toBe($photoKey)
        ->and($status['on_from'])->toBe('06:30')
        ->and($status['on_until'])->toBe('18:30');

    $this->post(route('api.v1.cameras.box-photos.store'), [
        'name' => 'p0002.wpx',
        'photo' => UploadedFile::fake()->createWithContent('p0002.wpx', $jpeg),
    ], $headers)->assertStatus(409)->assertJsonPath('error', 'not_encrypted');

    $sealed = boxCameraSeal($jpeg, $photoKey);
    $this->post(route('api.v1.cameras.box-photos.store'), [
        'name' => 'p0001.wpx',
        'photo' => UploadedFile::fake()->createWithContent('p0001.wpx', $sealed),
    ], $headers)->assertCreated();
    $this->post(route('api.v1.cameras.box-photos.store'), [
        'name' => 'p0001.wpx',
        'photo' => UploadedFile::fake()->createWithContent('p0001.wpx', $sealed),
    ], $headers)->assertOk()->assertJsonPath('data.stored', false);

    $photo = CameraPhoto::query()->withoutGlobalScopes()->sole();
    expect($photo->encrypted)->toBeTrue()
        ->and(Storage::disk('local')->get($photo->path))->toStartWith('WPX1')
        ->and(Storage::disk('local')->get($photo->path))->not->toContain($jpeg);

    $this->actingAs($admin)->get(route('cameras.photos.show', $photo))
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
    expect($this->actingAs($admin)->get(route('cameras.photos.show', $photo))->getContent())->toBe($jpeg);
    expect(AuditLog::query()->where('action', 'camera.photo_viewed')->count())->toBe(2);

    // Een tegel in de galerij geeft dezelfde foto, maar geen auditregel per tegel.
    expect($this->actingAs($admin)->get(route('cameras.photos.thumb', $photo))->assertOk()->getContent())->toBe($jpeg);
    expect(AuditLog::query()->where('action', 'camera.photo_viewed')->count())->toBe(2);

    // Een medewerker ziet ze niet.
    $employee = User::factory()->create(['tenant_id' => $point->tenant_id, 'role' => User::ROLE_EMPLOYEE]);
    $this->actingAs($employee)->get(route('cameras.photos.show', $photo))->assertForbidden();
    $this->actingAs($employee)->get(route('cameras.photos.thumb', $photo))->assertForbidden();

    // De beheerder zoekt ze op; dat komt in de audit.
    Tenancy::actAs($point->tenant_id);
    Livewire::actingAs($admin)->test(BoxPhotos::class, ['cameraId' => $photo->camera_id])
        ->assertDontSee('wire:key="box-photo-'.$photo->id.'"', false)
        ->call('showPhotos')
        ->assertSee('wire:key="box-photo-'.$photo->id.'"', false);
    Tenancy::forget();
    expect(AuditLog::query()->where('action', 'camera.photos_searched')->count())->toBe(1);

    // Na een week zijn ze weg.
    $this->travel(8)->days();
    app(PruneCameraPhotosAction::class)->handle();
    expect(CameraPhoto::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('toont aan een andere gebruiker dan de beheerder geen foto\'s', function () {
    [$point] = enrolledBoxCamera();
    $superuser = User::factory()->superuser()->create();
    Tenancy::actAs($point->tenant_id);
    $camera = Camera::query()->where('clock_point_id', $point->id)->sole();

    expect($superuser->can('requestPhotos', $camera))->toBeFalse();
    expect(ClockPoint::query()->find($point->id)->boxCamera?->is($camera))->toBeTrue();
});

it('schrijft de camera in de doos van een scherm onder een Unit in bij die Unit', function () {
    $tenant = \App\Models\Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);
    $location = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = \App\Models\Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    $code = app(\App\Actions\Screens\IssueScreenPairingCodeAction::class)->handle($unit, (int) $tenant->id, (int) $admin->id);
    Tenancy::forget();

    $claimToken = $this->postJson(route('api.v1.time.clock-displays.claim'), [
        'code' => $code,
        'device_hint' => 'AABBCCDDEEFF',
    ])->assertCreated()->json('claim_token');
    Tenancy::actAs($tenant->id);
    app(\App\Actions\Screens\ConfirmScreenClaimAction::class)->handle(
        \App\Models\ScreenClaim::query()->where('claim_token', $claimToken)->first(),
        (int) $tenant->id,
        (int) $admin->id,
    );
    Tenancy::forget();
    $device = $this->getJson(route('api.v1.time.clock-displays.claim-status', $claimToken))->json('device_token');
    $headers = ['X-WinProx-Clock-Key' => $device];

    expect($this->getJson(route('api.v1.time.clock-displays.ping'), $headers)->json('camera_share'))->toBeTrue();

    $pair = cameraKeypair();
    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $pair['public'],
    ], $headers)->assertOk()->json('ticket');
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $pair['public'],
        'signature' => cameraSign($pair, 'winprox-enroll:'.$ticket),
    ])->assertOk();

    $camera = Camera::query()->withoutGlobalScopes()->where('unit_id', $unit->id)->sole();
    expect($camera->isBox())->toBeTrue()->and($camera->clock_point_id)->toBeNull();
    expect($this->getJson(route('api.v1.time.clock-displays.ping'), $headers)->json('camera_share'))->toBeFalse();

    Tenancy::actAs($tenant->id);
    Livewire::actingAs($admin)->test(BoxPhotos::class, ['cameraId' => $camera->id])
        ->call('showPhotos')
        ->assertSee(__('camera.box.title'))
        ->assertSee(__('camera.box.empty'));
});

it('toont foto\'s van één dag en tijdvenster, houdt per camera een maximum en wist ze uit WinProx', function () {
    [$point, $cameraKey, $photoKey] = enrolledBoxCamera();
    $admin = User::factory()->admin()->create(['tenant_id' => $point->tenant_id]);
    $camera = Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->sole();
    $headers = ['X-WinProx-Camera-Key' => $cameraKey];
    $day = now(config('app.timezone'))->format('Y-m-d');

    $from = \Illuminate\Support\Carbon::createFromFormat('Y-m-d H:i', $day.' 10:00', config('app.timezone'));
    $this->travelTo($from->copy()->addMinutes(5));
    $name = strtoupper(dechex($from->getTimestamp() + 300)).'.WPX';
    $this->post(route('api.v1.cameras.box-photos.store'), [
        'name' => $name,
        'photo' => UploadedFile::fake()->createWithContent($name, boxCameraSeal("\xFF\xD8x\xFF\xD9", $photoKey)),
    ], $headers)->assertCreated();
    $photo = CameraPhoto::query()->withoutGlobalScopes()->sole();
    expect($photo->takenAt()?->getTimestamp())->toBe($from->getTimestamp() + 300);

    Tenancy::actAs($point->tenant_id);
    Livewire::actingAs($admin)->test(BoxPhotos::class, ['cameraId' => $camera->id])
        // Keuzelijst: alleen de dag en het uur waarin er een foto is.
        ->assertSee('<option value="'.$day.'">', false)
        ->set('photoDate', $day)
        ->assertSet('photoHour', '')
        ->assertSet('photoFrom', '00:00')
        ->assertSet('photoUntil', '23:59')
        // Uur: alleen 10 (daar is de foto), niet 9.
        ->assertSee('<option value="10">', false)
        ->assertDontSee('<option value="9">', false)
        ->set('photoHour', '10')
        ->assertSet('photoFrom', '10:00')
        ->assertSet('photoUntil', '11:00')
        ->call('showPhotos')
        ->assertSee('wire:key="box-photo-'.$photo->id.'"', false)
        ->set('photoFrom', '10:00')
        ->set('photoUntil', '09:00')
        ->call('showPhotos')
        ->assertHasErrors('photoUntil')
        ->set('photoFrom', '11:00')
        ->set('photoUntil', '12:00')
        ->call('showPhotos')
        ->assertDontSee('wire:key="box-photo-'.$photo->id.'"', false)
        ->set('photoFrom', '10:00')
        ->set('photoUntil', '10:30')
        ->call('showPhotos')
        ->assertSee('wire:key="box-photo-'.$photo->id.'"', false)
        // Ballon met datum en uur bij de foto.
        ->assertSee($from->copy()->addMinutes(5)->format('d/m/Y H:i:s'));
    Tenancy::forget();

    // Maximum per camera: de oudste gaat eerst weg.
    config(['camera.box_max_photos' => 1]);
    $newer = strtoupper(dechex($from->getTimestamp() + 400)).'.WPX';
    $this->post(route('api.v1.cameras.box-photos.store'), [
        'name' => $newer,
        'photo' => UploadedFile::fake()->createWithContent($newer, boxCameraSeal("\xFF\xD8y\xFF\xD9", $photoKey)),
    ], $headers)->assertCreated();
    app(PruneCameraPhotosAction::class)->handle();
    $photo = CameraPhoto::query()->withoutGlobalScopes()->sole();
    expect($photo->name)->toBe($newer);

    Tenancy::actAs($point->tenant_id);
    Livewire::actingAs($admin)->test(BoxPhotos::class, ['cameraId' => $camera->id])
        ->call('askDelete')
        ->assertSee(__('camera.box.delete_body'))
        ->call('deletePhotos');
    expect(CameraPhoto::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($photo->path))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'camera.photos_deleted')->sole()->payload['count'])->toBe(1);
});

it('laat een medewerker de doosfoto zien als de organisatie dat aanzet, zonder ze te wissen', function () {
    [$point, $cameraKey, $photoKey] = enrolledBoxCamera();
    \App\Models\Tenant::query()->whereKey($point->tenant_id)->update(['camera_photos_staff_enabled' => true]);
    $employee = User::factory()->create(['tenant_id' => $point->tenant_id, 'role' => User::ROLE_EMPLOYEE]);
    $jpeg = "\xFF\xD8\xFF\xE0".random_bytes(32)."\xFF\xD9";
    $this->post(route('api.v1.cameras.box-photos.store'), [
        'name' => 'p0003.wpx',
        'photo' => UploadedFile::fake()->createWithContent('p0003.wpx', boxCameraSeal($jpeg, $photoKey)),
    ], ['X-WinProx-Camera-Key' => $cameraKey])->assertCreated();

    $photo = CameraPhoto::query()->withoutGlobalScopes()->sole();
    $this->actingAs($employee)->get(route('cameras.photos.show', $photo))->assertOk();

    Tenancy::actAs($point->tenant_id);
    Livewire::actingAs($employee)->test(BoxPhotos::class, ['cameraId' => $photo->camera_id])
        ->call('showPhotos')
        ->assertSee('wire:key="box-photo-'.$photo->id.'"', false)
        ->call('deletePhotos')
        ->assertForbidden();
    expect(CameraPhoto::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('toont de foto\'s per dag en bladert in het grote venster met pijltjes', function () {
    [$point, $cameraKey, $photoKey] = enrolledBoxCamera();
    $admin = User::factory()->admin()->create(['tenant_id' => $point->tenant_id]);
    $camera = Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->sole();
    $headers = ['X-WinProx-Camera-Key' => $cameraKey];

    $ids = [];
    foreach ([0, 60, 120] as $offset) {
        $name = strtoupper(dechex(now()->getTimestamp() + $offset)).'.WPX';
        $ids[] = $this->post(route('api.v1.cameras.box-photos.store'), [
            'name' => $name,
            'photo' => UploadedFile::fake()->createWithContent($name, boxCameraSeal("\xFF\xD8x\xFF\xD9", $photoKey)),
        ], $headers)->assertCreated()->json('data.id');
    }
    $newest = CameraPhoto::query()->withoutGlobalScopes()->orderByDesc('id')->pluck('id')->all();

    Tenancy::actAs($point->tenant_id);
    Livewire::actingAs($admin)->test(BoxPhotos::class, ['cameraId' => $camera->id])
        ->call('showPhotos')
        ->assertSee('data-photo-gallery', false)
        ->call('openPhoto', $newest[0])
        ->assertSee(__('camera.box.position', ['current' => 1, 'total' => 3]))
        ->call('previousPhoto')
        ->assertSet('openPhotoId', $newest[0])
        ->call('nextPhoto')
        ->assertSet('openPhotoId', $newest[1])
        ->assertSee(__('camera.box.position', ['current' => 2, 'total' => 3]))
        ->call('nextPhoto')
        ->call('nextPhoto')
        ->assertSet('openPhotoId', $newest[2]);
});

it('toont bij Toestellen per organisatie hoeveel ruimte de camerafoto\'s innemen', function () {
    [$point, $cameraKey, $photoKey] = enrolledBoxCamera();
    $name = strtoupper(dechex(now()->getTimestamp())).'.WPX';
    $sealed = boxCameraSeal("\xFF\xD8x\xFF\xD9", $photoKey);
    $this->post(route('api.v1.cameras.box-photos.store'), [
        'name' => $name,
        'photo' => UploadedFile::fake()->createWithContent($name, $sealed),
    ], ['X-WinProx-Camera-Key' => $cameraKey])->assertCreated();

    expect(CameraPhoto::query()->withoutGlobalScopes()->sole()->bytes)->toBe(strlen($sealed));

    $usage = app(\App\Actions\Ops\ListCameraPhotoUsageAction::class)->handle();
    expect($usage)->toHaveCount(1)
        ->and($usage[0]['photos'])->toBe(1)
        ->and($usage[0]['bytes'])->toBe(strlen($sealed))
        ->and($usage[0]['tenant'])->toBe(\App\Models\Tenant::query()->find($point->tenant_id)->name);

    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(\App\Livewire\Platform\Devices::class)
        ->assertSee(__('ops.devices.photo_usage_title'))
        ->assertSee(\App\Models\Tenant::query()->find($point->tenant_id)->name)
        ->assertSee(__('ops.devices.photo_usage_total', ['size' => '0,0']))
        ->assertSee(__('ops.devices.photo_usage_rule_series'))
        ->assertSee(__('ops.devices.photo_usage_rule_keep', ['days' => 7, 'max' => '4.000']));
});

it('toont de bewaarregels van de camerafoto\'s in MB en volgens de instellingen', function () {
    config(['camera.box_retention_days' => 3, 'camera.box_max_photos' => 1500, 'camera.retention_days' => 20]);
    $point = enrolledBoxCamera()[0];
    $camera = Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->sole();
    CameraPhoto::query()->create([
        'tenant_id' => $point->tenant_id,
        'camera_id' => $camera->id,
        'path' => 'cameras/test/a.wpx',
        'mime' => 'image/jpeg',
        'encrypted' => true,
        'name' => 'a.wpx',
        'bytes' => 3 * 1048576 + 524288,
    ]);

    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(\App\Livewire\Platform\Devices::class)
        ->assertSee(__('ops.devices.photo_usage_row', ['photos' => 1, 'size' => '3,5']))
        ->assertSee(__('ops.devices.photo_usage_total', ['size' => '3,5']))
        ->assertSee(__('ops.devices.photo_usage_rule_keep', ['days' => 3, 'max' => '1.500']))
        ->assertSee(__('ops.devices.photo_usage_rule_wifi', ['days' => 20]))
        ->assertSee(__('ops.devices.photo_usage_rule_cleanup'));
});

it('laat de beheerder de bewaarde foto\'s zien nadat de camera losgekoppeld is', function () {
    [$point, $cameraKey, $photoKey] = enrolledBoxCamera();
    $admin = User::factory()->admin()->create(['tenant_id' => $point->tenant_id]);
    $camera = Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->sole();
    $this->post(route('api.v1.cameras.box-photos.store'), [
        'name' => 'p0001.wpx',
        'photo' => UploadedFile::fake()->createWithContent('p0001.wpx', boxCameraSeal("\xFF\xD8z\xFF\xD9", $photoKey)),
    ], ['X-WinProx-Camera-Key' => $cameraKey])->assertCreated();
    $photo = CameraPhoto::query()->withoutGlobalScopes()->sole();

    app(\App\Actions\Cameras\UnlinkCameraAction::class)->handle($camera, (int) $camera->tenant_id, null);
    $camera->refresh();
    expect($camera->isLinked())->toBeFalse()->and($camera->isBox())->toBeFalse();

    Tenancy::actAs($point->tenant_id);
    Livewire::actingAs($admin)
        ->test(\App\Livewire\Time\ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertSeeLivewire(BoxPhotos::class);
    Livewire::actingAs($admin)->test(BoxPhotos::class, ['cameraId' => $camera->id])
        ->call('showPhotos')
        ->assertHasNoErrors()
        ->assertSee('wire:key="box-photo-'.$photo->id.'"', false);
    Tenancy::forget();
    expect($this->actingAs($admin)->get(route('cameras.photos.show', $photo))->getContent())->toBe("\xFF\xD8z\xFF\xD9");

    // De beheerder wist ze; daarna verdwijnt het blok.
    Tenancy::actAs($point->tenant_id);
    Livewire::actingAs($admin)->test(BoxPhotos::class, ['cameraId' => $camera->id])
        ->call('askDelete')
        ->call('deletePhotos')
        ->assertHasNoErrors();
    expect(CameraPhoto::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($photo->path))->toBeFalse();
    Livewire::actingAs($admin)
        ->test(\App\Livewire\Time\ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertDontSeeLivewire(BoxPhotos::class);
    Tenancy::forget();
});
