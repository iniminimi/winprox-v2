<?php

use App\Actions\PhotoAlbum\BuildUnitAlbumZipAction;
use App\Actions\PhotoAlbum\DeliverUnitAlbumSendAction;
use App\Actions\PhotoAlbum\SendUnitAlbumPhotosAction;
use App\Actions\PhotoAlbum\UploadUnitAlbumPhotoAction;
use App\Actions\Retention\PruneUnitAlbumPhotosAction;
use App\Data\PhotoAlbum\SendUnitAlbumPhotosData;
use App\Enums\UnitAlbumSendStatus;
use App\Jobs\SendUnitAlbumMailJob;
use App\Livewire\Pages\PhotoAlbumIndex;
use App\Mail\UnitAlbumPhotosMail;
use App\Enums\WorkShiftStatus;
use App\Models\AuditLog;
use App\Models\ClockPoint;
use App\Models\EmailUnsubscribe;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\UnitAlbumPhoto;
use App\Models\UnitAlbumRecipient;
use App\Models\UnitAlbumSend;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkShift;
use App\Support\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

function albumContext(array $tenantAttrs = []): array
{
    Storage::fake('local');
    $tenant = Tenant::factory()->create(['photo_album_enabled' => true, ...$tenantAttrs]);
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id, 'name' => 'Lokaal 1']);
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id]);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    return [$tenant, $unit, $worker, $admin];
}

function clockInForAlbum(Unit $unit, Worker $worker): void
{
    $clock = ClockPoint::factory()->create([
        'tenant_id' => $unit->tenant_id,
        'location_id' => $unit->location_id,
    ]);
    $open = WorkShift::query()
        ->where('worker_id', $worker->id)
        ->where('status', WorkShiftStatus::Open)
        ->first();
    if ($open === null) {
        $open = WorkShift::factory()->create([
            'tenant_id' => $unit->tenant_id,
            'worker_id' => $worker->id,
            'internal_team_id' => $worker->internal_team_id,
            'status' => WorkShiftStatus::Open,
            'clock_in_at' => now(),
        ]);
    }
    $open->forceFill([
        'clock_in_clock_point_id' => $clock->id,
        'presence_clock_point_id' => null,
    ])->save();
}

function albumPhoto(Unit $unit, Worker $worker): UnitAlbumPhoto
{
    clockInForAlbum($unit, $worker);

    return app(UploadUnitAlbumPhotoAction::class)->handle($unit, UploadedFile::fake()->image('a.jpg', 100, 100), (int) $unit->tenant_id, $worker);
}

it('toont een medewerker alleen het album van haar locatie', function () {
    [$tenant, $unit, $worker] = albumContext();
    $awayLocation = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Andere']);
    $awayUnit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $awayLocation->id,
        'name' => 'Lokaal Weg',
    ]);
    albumPhoto($unit, $worker);
    $awayPhoto = albumPhoto($awayUnit, $worker);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $employee->locations()->sync([$unit->location_id]);

    Livewire::actingAs($employee)
        ->test(PhotoAlbumIndex::class)
        ->assertSee('Lokaal 1')
        ->assertDontSee('Lokaal Weg');

    $this->actingAs($employee)
        ->get(route('photo-album.photos.show', $awayPhoto))
        ->assertForbidden();
});

it('bewaart foto privé en stopt bij het maximum per dag', function () {
    [, $unit, $worker] = albumContext();
    config(['unit_photo_album.max_photos_per_day' => 2]);

    $photo = albumPhoto($unit, $worker);
    albumPhoto($unit, $worker);

    Storage::disk('local')->assertExists($photo->path);
    expect($photo->path)->toStartWith('unit-album/'.$unit->tenant_id.'/'.$unit->id.'/');
    expect(fn () => albumPhoto($unit, $worker))->toThrow(InvalidArgumentException::class, 'album_day_full');
});

it('tekent de stempel onderaan in de foto en schaalt mee met de breedte', function () {
    [, $unit, $worker] = albumContext();
    clockInForAlbum($unit, $worker);
    $upload = app(UploadUnitAlbumPhotoAction::class);

    $narrow = $upload->handle($unit, UploadedFile::fake()->image('narrow.jpg', 300, 80), (int) $unit->tenant_id, $worker);
    $wide = $upload->handle($unit, UploadedFile::fake()->image('wide.jpg', 800, 80), (int) $unit->tenant_id, $worker);

    $narrowImage = imagecreatefromstring((string) Storage::disk('local')->get($narrow->path));
    $wideImage = imagecreatefromstring((string) Storage::disk('local')->get($wide->path));

    expect(imagesx($narrowImage))->toBe(300)
        ->and(imagesy($narrowImage))->toBeGreaterThan(80)
        ->and(imagesx($wideImage))->toBe(800)
        ->and(imagesy($wideImage) - 80)->toBeGreaterThan(imagesy($narrowImage) - 80);

    $barHasWhite = false;
    $barHasBlack = false;
    for ($y = 80; $y < imagesy($narrowImage); $y += 2) {
        for ($x = 0; $x < 300; $x += 4) {
            $rgb = imagecolorat($narrowImage, $x, $y);
            $red = ($rgb >> 16) & 0xFF;
            $green = ($rgb >> 8) & 0xFF;
            $blue = $rgb & 0xFF;
            if ($red > 200 && $green > 200 && $blue > 200) {
                $barHasWhite = true;
            }
            if ($red < 30 && $green < 30 && $blue < 30) {
                $barHasBlack = true;
            }
        }
    }

    expect($barHasWhite)->toBeTrue()->and($barHasBlack)->toBeTrue();

    imagedestroy($narrowImage);
    imagedestroy($wideImage);
});

it('weigert een albumfoto zonder open dienst op die locatie', function () {
    [, $unit, $worker] = albumContext();

    expect(fn () => app(UploadUnitAlbumPhotoAction::class)->handle(
        $unit,
        UploadedFile::fake()->image('a.jpg', 40, 40),
        (int) $unit->tenant_id,
        $worker,
    ))->toThrow(InvalidArgumentException::class, 'album_not_clocked_in');

    $elsewhere = Location::factory()->create(['tenant_id' => $unit->tenant_id]);
    $clock = ClockPoint::factory()->create([
        'tenant_id' => $unit->tenant_id,
        'location_id' => $elsewhere->id,
    ]);
    WorkShift::factory()->create([
        'tenant_id' => $unit->tenant_id,
        'worker_id' => $worker->id,
        'internal_team_id' => $worker->internal_team_id,
        'clock_in_clock_point_id' => $clock->id,
        'status' => WorkShiftStatus::Open,
        'clock_in_at' => now(),
    ]);

    expect(fn () => app(UploadUnitAlbumPhotoAction::class)->handle(
        $unit,
        UploadedFile::fake()->image('a.jpg', 40, 40),
        (int) $unit->tenant_id,
        $worker,
    ))->toThrow(InvalidArgumentException::class, 'album_not_clocked_in');
});

it('weigert upload als het album uit staat of in Checkmate', function () {
    [$tenant, $unit, $worker] = albumContext();
    $tenant->update(['photo_album_enabled' => false]);
    expect(fn () => albumPhoto($unit->fresh(), $worker))->toThrow(InvalidArgumentException::class, 'album_disabled');

    [, $cmUnit, $cmWorker] = albumContext(['checkmate_mode' => true]);
    expect(fn () => albumPhoto($cmUnit, $cmWorker))->toThrow(InvalidArgumentException::class, 'album_disabled');
});

it('stuurt naar één ontvanger in mails van maximaal 8 foto\'s en bewaart het adres', function () {
    Queue::fake();
    [$tenant, $unit, $worker, $admin] = albumContext();
    $ids = collect(range(1, 10))->map(fn () => albumPhoto($unit, $worker)->id)->all();

    $sends = app(SendUnitAlbumPhotosAction::class)->handle(
        new SendUnitAlbumPhotosData($unit->id, $ids, 'Ouder@Example.com', 'mama van Lotte'),
        $tenant->id,
        $admin->id,
    );

    expect($sends)->toHaveCount(2)
        ->and($sends->pluck('photo_count')->all())->toBe([8, 2])
        ->and($sends->pluck('recipient_email')->unique()->all())->toBe(['ouder@example.com']);
    expect(UnitAlbumRecipient::query()->where('unit_id', $unit->id)->first())
        ->email->toBe('ouder@example.com')
        ->description->toBe('mama van Lotte');
    Queue::assertPushed(SendUnitAlbumMailJob::class, 2);
});

it('weigert meteen een afgemeld adres met een melding', function () {
    Queue::fake();
    [$tenant, $unit, $worker, $admin] = albumContext();
    EmailUnsubscribe::query()->create(['email' => 'weg@example.com', 'source' => 'voluntary', 'unsubscribed_at' => now()]);
    $photo = albumPhoto($unit, $worker);

    expect(fn () => app(SendUnitAlbumPhotosAction::class)->handle(
        new SendUnitAlbumPhotosData($unit->id, [$photo->id], 'weg@example.com'),
        $tenant->id,
        $admin->id,
    ))->toThrow(InvalidArgumentException::class, 'unsubscribed');
    expect(UnitAlbumSend::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('plant mails boven de uurlimiet per tenant later in', function () {
    Queue::fake();
    config(['unit_photo_album.mails_per_hour_per_tenant' => 2, 'unit_photo_album.max_photos_per_mail' => 1]);
    [$tenant, $unit, $worker, $admin] = albumContext();
    $ids = collect(range(1, 3))->map(fn () => albumPhoto($unit, $worker)->id)->all();

    $sends = app(SendUnitAlbumPhotosAction::class)->handle(new SendUnitAlbumPhotosData($unit->id, $ids, 'ouder@example.com'), $tenant->id, $admin->id);

    expect($sends[0]->scheduled_at->isFuture())->toBeFalse()
        ->and($sends[2]->scheduled_at->greaterThan(now()->addMinutes(55)))->toBeTrue();
});

it('verstuurt de mail met ingesloten foto\'s en markeert afgemeld als niet verstuurd', function () {
    Mail::fake();
    [$tenant, $unit, $worker, $admin] = albumContext();
    $photo = albumPhoto($unit, $worker);
    $send = UnitAlbumSend::factory()->create(['tenant_id' => $tenant->id, 'unit_id' => $unit->id, 'user_id' => $admin->id, 'recipient_email' => 'ouder@example.com', 'photo_ids' => [$photo->id], 'photo_count' => 1]);

    app(DeliverUnitAlbumSendAction::class)->handle($send->id);
    expect($send->fresh()->status)->toBe(UnitAlbumSendStatus::Sent);
    Mail::assertSent(UnitAlbumPhotosMail::class, fn ($mail) => $mail->hasTo('ouder@example.com'));

    EmailUnsubscribe::query()->create(['email' => 'later@example.com', 'source' => 'voluntary', 'unsubscribed_at' => now()]);
    $blocked = UnitAlbumSend::factory()->create(['tenant_id' => $tenant->id, 'unit_id' => $unit->id, 'recipient_email' => 'later@example.com', 'photo_ids' => [$photo->id], 'photo_count' => 1]);
    app(DeliverUnitAlbumSendAction::class)->handle($blocked->id);
    expect($blocked->fresh()->status)->toBe(UnitAlbumSendStatus::BlockedUnsubscribed);
});

it('rendert de mail met cid-afbeeldingen zonder links naar foto\'s', function () {
    [$tenant, $unit, $worker] = albumContext();
    $photo = albumPhoto($unit, $worker);
    $send = UnitAlbumSend::factory()->create(['tenant_id' => $tenant->id, 'unit_id' => $unit->id, 'photo_ids' => [$photo->id], 'photo_count' => 1]);

    $send->load('unit.tenant', 'user');
    expect((new UnitAlbumPhotosMail($send, collect([$photo])))->render())
        ->toContain('data:image/')->toContain('Lokaal 1')->toContain('Hallo,')
        ->toContain((string) $send->user?->name)
        ->toContain('Veel groeten,')
        ->not->toContain('font-size: 8px')
        ->not->toContain('unit-album/')
        ->not->toContain('na een week gewist');

    config(['mail.default' => 'array']);
    Mail::to('ouder@example.com')->send(new UnitAlbumPhotosMail($send, collect([$photo])));
    $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();

    expect($sent->getHtmlBody())->toContain('cid:')->not->toContain('unit-album/')
        ->and(collect($sent->getAttachments())->filter(fn ($part) => $part->getDisposition() === 'inline'))->toHaveCount(1)
        ->and($sent->getHeaders()->has('List-Unsubscribe'))->toBeFalse()
        ->and($sent->getHtmlBody())->not->toContain('/u/');
});

it('wist foto\'s na de bewaartermijn', function () {
    [, $unit, $worker] = albumContext();
    $old = albumPhoto($unit, $worker);
    $old->forceFill(['created_at' => now()->subDays(8)])->save();
    $fresh = albumPhoto($unit, $worker);

    app(PruneUnitAlbumPhotosAction::class)->handle();

    expect(UnitAlbumPhoto::query()->pluck('id')->all())->toBe([$fresh->id]);
    Storage::disk('local')->assertMissing($old->path);
});

it('toont in het album alleen units en dagen met foto\'s', function () {
    [$tenant, $unit, $worker, $admin] = albumContext();
    Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $unit->location_id,
        'name' => 'Leeg lokaal',
    ]);
    albumPhoto($unit, $worker);
    $older = albumPhoto($unit, $worker);
    $older->forceFill([
        'taken_on' => now()->subDays(3)->toDateString(),
        'created_at' => now()->subDays(3),
    ])->save();

    $today = now()->translatedFormat('l d-m-Y');
    $threeDaysAgo = now()->subDays(3)->translatedFormat('l d-m-Y');
    $yesterday = now()->subDay()->translatedFormat('l d-m-Y');

    Livewire::actingAs($admin)->test(PhotoAlbumIndex::class)
        ->assertSee('Lokaal 1')
        ->assertDontSee('Leeg lokaal')
        ->assertSee($today)
        ->assertSee($threeDaysAgo)
        ->assertDontSee($yesterday)
        ->assertSee('images/icons/album.png', false)
        ->assertSeeHtml('wp-photo-grid--gallery')
        ->assertSeeHtml('wp-photo-thumb')
        ->assertSeeHtml('wp-photo-remove')
        ->assertSeeHtml('wp-photo-lightbox')
        ->set('unitId', $unit->id + 999)
        ->assertSee('Lokaal 1')
        ->assertDontSee('Leeg lokaal');
});

it('toont verstuurd wanneer de albummail meteen vertrekt', function () {
    Mail::fake();
    [, $unit, $worker, $admin] = albumContext();
    $photo = albumPhoto($unit, $worker);

    Livewire::actingAs($admin)->test(PhotoAlbumIndex::class)
        ->set('selectedPhotoIds', [$photo->id])
        ->set('recipientEmail', 'ouder@example.com')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSee(trans_choice('photo_album.send.sent', 1, ['count' => 1]))
        ->assertDontSee(trans_choice('photo_album.send.queued', 1, ['count' => 1]));

    expect(UnitAlbumSend::query()->first()?->status)->toBe(UnitAlbumSendStatus::Sent);
});

it('backoffice toont het album en schermt andere tenants af', function () {
    Queue::fake();
    [$tenant, $unit, $worker, $admin] = albumContext();
    $photo = albumPhoto($unit, $worker);

    Livewire::actingAs($admin)->test(PhotoAlbumIndex::class)
        ->assertSee('Lokaal 1')
        ->set('selectedPhotoIds', [$photo->id])
        ->set('recipientEmail', 'ouder@example.com')
        ->call('send')
        ->assertHasNoErrors();
    expect(UnitAlbumSend::query()->count())->toBe(1);

    $this->actingAs($admin)->get(route('photo-album.photos.show', $photo))->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private');

    [, , , $otherAdmin] = albumContext();
    $this->actingAs($otherAdmin)->get(route('photo-album.photos.show', $photo))->assertNotFound();
});

/**
 * @return list<string>
 */
function albumZipNames(string $binary): array
{
    $path = tempnam(sys_get_temp_dir(), 'wp-test-zip-');
    file_put_contents($path, $binary);
    $zip = new ZipArchive;
    $zip->open($path);
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = (string) $zip->getNameIndex($i);
    }
    $zip->close();
    unlink($path);
    sort($names);

    return $names;
}

it('downloadt precies de geselecteerde foto\'s als zip, logt dat en ruimt het tijdelijke bestand op', function () {
    [, $unit, $worker, $admin] = albumContext();
    $first = albumPhoto($unit, $worker);
    albumPhoto($unit, $worker);
    $third = albumPhoto($unit, $worker);
    $day = $first->taken_on->toDateString();
    $tmpBefore = glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'wp-album-*') ?: [];

    $component = Livewire::actingAs($admin)->test(PhotoAlbumIndex::class)
        ->set('selectedPhotoIds', [$first->id, $third->id])
        ->call('download')
        ->assertHasNoErrors()
        ->assertFileDownloaded('fotoalbum-lokaal-1-'.$day.'.zip')
        ->assertSet('selectedPhotoIds', [$first->id, $third->id]);

    $binary = base64_decode((string) data_get($component->effects, 'download.content'));
    expect(albumZipNames($binary))->toBe(['lokaal-1-'.$day.'-01.jpg', 'lokaal-1-'.$day.'-02.jpg'])
        ->and(glob(sys_get_temp_dir().DIRECTORY_SEPARATOR.'wp-album-*') ?: [])->toBe($tmpBefore);

    $log = AuditLog::query()->where('action', 'unit_album.photos_downloaded')->sole();
    expect($log->user_id)->toBe($admin->id)
        ->and($log->payload['photo_count'])->toBe(2)
        ->and($log->payload['photo_ids'])->toBe([(int) $first->id, (int) $third->id]);
});

it('weigert foto\'s van een andere unit of tenant en ontbrekende bestanden in de zip', function () {
    [$tenant, $unit, $worker, $admin] = albumContext();
    $photo = albumPhoto($unit, $worker);
    $otherUnit = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $unit->location_id, 'name' => 'Lokaal 2']);
    $otherUnitPhoto = albumPhoto($otherUnit, $worker);

    Livewire::actingAs($admin)->test(PhotoAlbumIndex::class)
        ->set('unitId', $unit->id)
        ->set('selectedPhotoIds', [$photo->id, $otherUnitPhoto->id])
        ->call('download')
        ->assertHasErrors('selectedPhotoIds')
        ->assertNoFileDownloaded();

    $build = app(BuildUnitAlbumZipAction::class);
    [$otherTenant] = albumContext();
    expect(fn () => $build->handle((int) $otherTenant->id, (int) $unit->id, [(int) $photo->id], (int) $admin->id))
        ->toThrow(InvalidArgumentException::class, 'unit_unavailable');

    Tenancy::actAs($tenant->id);
    Storage::disk('local')->delete($photo->path);
    expect(fn () => $build->handle((int) $tenant->id, (int) $unit->id, [(int) $photo->id], (int) $admin->id))
        ->toThrow(InvalidArgumentException::class, 'photos_unavailable');
    expect(AuditLog::query()->where('action', 'unit_album.photos_downloaded')->exists())->toBeFalse();
});

it('weigert downloaden zonder rechten op het album', function () {
    [, $unit, $worker, $admin] = albumContext();
    $photo = albumPhoto($unit, $worker);

    $component = Livewire::actingAs($admin)->test(PhotoAlbumIndex::class)
        ->set('selectedPhotoIds', [$photo->id]);
    $admin->tenant->forceFill(['photo_album_enabled' => false])->save();

    $component->call('download')->assertForbidden();
});
