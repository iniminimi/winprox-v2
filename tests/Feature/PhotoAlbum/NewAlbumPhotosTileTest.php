<?php

declare(strict_types=1);

use App\Livewire\Dashboard;
use App\Livewire\Pages\PhotoAlbumIndex;
use App\Models\Category;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\UnitAlbumPhoto;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/** Zelfde opzet als UnlockWorkersTest: zonder data toont het beginscherm de onboarding. */
function newAlbumPhotosTenant(bool $albumEnabled = true): array
{
    Storage::fake('local');
    [$tenant, $admin] = tenantWithAdmin();
    $tenant->forceFill(['photo_album_enabled' => $albumEnabled])->save();
    Tenancy::actAs($tenant->id);
    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);

    return [$tenant, $admin, $unit];
}

function newAlbumPhoto(Tenant $tenant, Unit $unit, array $attributes = []): UnitAlbumPhoto
{
    return UnitAlbumPhoto::factory()->create([
        'tenant_id' => $tenant->id,
        'unit_id' => $unit->id,
        ...$attributes,
    ]);
}

it('toont geen tegel zonder nieuwe foto\'s', function () {
    [, $admin] = newAlbumPhotosTenant();

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertDontSeeHtml('data-wp-new-album-photos-tile');
});

it('toont het aantal nieuwe foto\'s met een link naar het fotoalbum', function () {
    [$tenant, $admin, $unit] = newAlbumPhotosTenant();
    newAlbumPhoto($tenant, $unit);
    newAlbumPhoto($tenant, $unit);
    newAlbumPhoto($tenant, $unit, ['created_at' => now()->subDays(30)]);

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertSeeHtml('data-wp-new-album-photos-tile')
        ->assertSeeHtml('href="'.route('photo-album.index').'"')
        ->assertSee(trans_choice('dashboard.new_album_photos.tile', 2))
        ->assertDontSeeHtml('images/icons/album.png')
        ->assertViewHas('newAlbumPhotoCount', 2);
});

it('verbergt de tegel na een bezoek aan het fotoalbum tot er een nieuwe foto bijkomt', function () {
    [$tenant, $admin, $unit] = newAlbumPhotosTenant();
    newAlbumPhoto($tenant, $unit);

    Livewire::actingAs($admin)->test(PhotoAlbumIndex::class);

    Livewire::actingAs($admin->refresh())
        ->test(Dashboard::class)
        ->assertDontSeeHtml('data-wp-new-album-photos-tile');

    newAlbumPhoto($tenant, $unit);

    Livewire::actingAs($admin->refresh())
        ->test(Dashboard::class)
        ->assertSeeHtml('data-wp-new-album-photos-tile')
        ->assertViewHas('newAlbumPhotoCount', 1);
});

it('telt foto\'s van een andere organisatie of een inactieve unit niet mee', function () {
    [$tenant, $admin, $unit] = newAlbumPhotosTenant();
    $inactive = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $unit->location_id, 'is_active' => false]);
    newAlbumPhoto($tenant, $inactive);
    $other = Tenant::factory()->create(['photo_album_enabled' => true]);
    $otherUnit = Unit::factory()->create([
        'tenant_id' => $other->id,
        'location_id' => Location::factory()->create(['tenant_id' => $other->id])->id,
    ]);
    newAlbumPhoto($other, $otherUnit);

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertDontSeeHtml('data-wp-new-album-photos-tile');
});

it('toont geen tegel als het fotoalbum uit staat', function () {
    [$tenant, $admin, $unit] = newAlbumPhotosTenant(albumEnabled: false);
    newAlbumPhoto($tenant, $unit);

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertDontSeeHtml('data-wp-new-album-photos-tile');
});
