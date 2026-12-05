<?php

use App\Livewire\Locations\Index;
use App\Livewire\Locations\Show as LocationShow;
use App\Models\CategoryTranslation;
use App\Models\Category;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/**
 * @return array{0: Tenant, 1: User}
 */
function setupTenantAdminForLocations(): array
{
    $tenant = Tenant::factory()->create(['name' => 'Acme NV']);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    InternalTeam::factory()->create(['tenant_id' => $tenant->id]);

    return [$tenant, $admin];
}

it('toont op Locaties geen categorieënlijst', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    Category::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Onderhoud']);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->assertSet('section', 'locations')
        ->assertSee(__('locations.title'))
        ->assertSee(\App\Support\PageHelp::for('locations.list')['title'], false)
        ->assertDontSee('Onderhoud')
        ->assertDontSee(__('locations.categories.add'));
});

it('toont op Categorieën alleen categorieën', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    Category::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Onderhoud']);
    \App\Models\Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Magazijn']);

    Livewire::actingAs($admin)
        ->test(Index::class, ['section' => 'categories'])
        ->assertSet('section', 'categories')
        ->assertSee(__('locations.categories.title'))
        ->assertSee(__('locations.categories.add'))
        ->assertSee('images/icons/category.png', false)
        ->assertSee('Onderhoud')
        ->assertSee(__('common.button.edit'))
        ->assertSee(__('common.button.delete'))
        ->assertSee(\App\Support\PageHelp::for('locations.categories')['title'], false)
        ->assertDontSee('Magazijn')
        ->assertDontSee(__('locations.add'));
});

it('pulst de categorie-knop wanneer er nog geen categorieën zijn', function () {
    [, $admin] = setupTenantAdminForLocations();

    Livewire::actingAs($admin)
        ->test(Index::class, ['section' => 'categories'])
        ->assertSee(__('locations.onboarding.title_categories'), false)
        ->assertSee(__('locations.onboarding.text_categories'), false)
        ->assertSeeHtml('wp-btn--prio-pulse');
});

it('pulst de categorie-knop niet wanneer er categorieën zijn', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    Category::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Onderhoud']);

    Livewire::actingAs($admin)
        ->test(Index::class, ['section' => 'categories'])
        ->assertDontSeeHtml('wp-btn--prio-pulse');
});

it('verwijst van Locaties naar Categorieën wanneer er nog geen categorieën zijn', function () {
    [, $admin] = setupTenantAdminForLocations();

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->assertSee(__('locations.onboarding.title_categories'), false)
        ->assertSee(__('locations.onboarding.go_to_categories'), false)
        ->assertSee(route('locations.index', ['section' => 'categories']), false)
        ->assertDontSeeHtml('wp-btn--prio-pulse');
});

it('toont locaties-onboarding en pulst de locatie-knop wanneer er categorieën zijn maar nog geen locaties', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    Category::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Onderhoud']);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->assertSee(__('locations.onboarding.title_locations'), false)
        ->assertDontSee(__('locations.onboarding.title_categories'), false)
        ->assertSeeHtml('wp-btn--prio-pulse');
});

it('toont units-onboarding op Locaties wanneer er een locatie is maar nog geen units', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    Category::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Onderhoud']);
    $location = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Gebouw Kustlaan']);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->assertSee(__('dashboard.onboarding.units.title'), false)
        ->assertSee(__('dashboard.onboarding.units.button'), false)
        ->assertSee(route('locations.show', $location), false)
        ->assertSee('Gebouw Kustlaan')
        ->assertDontSee(__('locations.onboarding.title_locations'), false)
        ->assertDontSeeHtml('wp-btn--prio-pulse');
});

it('verbergt onboarding en pulst niet wanneer er minstens één locatie met units is', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    Category::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Onderhoud']);
    $location = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Magazijn']);
    \App\Models\Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
    ]);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->assertDontSee(__('locations.onboarding.title_locations'), false)
        ->assertDontSee(__('locations.onboarding.title_categories'), false)
        ->assertDontSee(__('dashboard.onboarding.units.button'), false)
        ->assertDontSeeHtml('wp-btn--prio-pulse');
});

it('laat een admin een categorie bewerken via Categorieën', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $category = Category::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Oud']);

    Livewire::actingAs($admin)
        ->test(Index::class, ['section' => 'categories'])
        ->call('openEditCategory', $category->id)
        ->assertSet('editingCategoryId', $category->id)
        ->assertSet('showCategoriesModal', true)
        ->assertSet('categoryName', 'Oud')
        ->set('categoryName', 'Nieuw')
        ->set('selectedCategoryTeamIds', [$team->id])
        ->call('saveCategory')
        ->assertHasNoErrors()
        ->assertSet('showCategoriesModal', false)
        ->assertSet('editingCategoryId', null);

    expect($category->fresh()->name)->toBe('Nieuw');
});

it('laat een admin vroegere meldingen uitzetten via Categorie bewerken', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $category = Category::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Kamers',
        'show_previous_issues' => true,
    ]);

    Livewire::actingAs($admin)
        ->test(Index::class, ['section' => 'categories'])
        ->call('openEditCategory', $category->id)
        ->assertSet('categoryShowPreviousIssues', true)
        ->set('selectedCategoryTeamIds', [$team->id])
        ->set('categoryShowPreviousIssues', false)
        ->call('saveCategory')
        ->assertHasNoErrors();

    expect($category->fresh()->show_previous_issues)->toBeFalse();
});

it('sluit de categorie-modal na annuleren tijdens bewerken', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $category = Category::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Oud']);

    Livewire::actingAs($admin)
        ->test(Index::class, ['section' => 'categories'])
        ->call('openEditCategory', $category->id)
        ->assertSet('showCategoriesModal', true)
        ->call('cancelEditCategory')
        ->assertSet('showCategoriesModal', false)
        ->assertSet('editingCategoryId', null);
});

it('laat een admin een categorievertaling opslaan vanuit bewerken', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $category = Category::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Voertuigen',
        'original_language' => 'nl',
    ]);
    $category->teams()->sync([$team->id]);

    Livewire::actingAs($admin)
        ->test(Index::class, ['section' => 'categories'])
        ->call('openEditCategory', $category->id)
        ->set('categoryPreviewLocale', 'en')
        ->set('categoryTranslationName', 'Vehicles')
        ->call('saveCategoryTranslationOverride')
        ->assertHasNoErrors();

    $translation = CategoryTranslation::query()
        ->where('category_id', $category->id)
        ->where('locale', 'en')
        ->first();

    expect($translation)->not->toBeNull()
        ->and($translation?->name)->toBe('Vehicles');
});

it('laat een medewerker categorieën zien maar niet bewerken', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $other = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $category = Category::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Onderhoud',
        'original_language' => 'nl',
        'allow_gps_location' => false,
    ]);
    $category->teams()->sync([$team->id]);

    $gate = \Illuminate\Support\Facades\Gate::forUser($employee);
    expect($gate->allows('view', $category))->toBeTrue()
        ->and($gate->allows('update', $category))->toBeFalse()
        ->and($gate->allows('syncTeams', $category))->toBeFalse()
        ->and(\Illuminate\Support\Facades\Gate::forUser($admin)->allows('update', $category))->toBeTrue()
        ->and(\Illuminate\Support\Facades\Gate::forUser($admin)->allows('syncTeams', $category))->toBeTrue();

    $component = Livewire::actingAs($employee)
        ->test(Index::class, ['section' => 'categories'])
        ->assertSee('Onderhoud')
        ->assertSee(__('common.button.view'))
        ->call('openEditCategory', $category->id)
        ->assertSet('showCategoriesModal', true)
        ->assertSee(__('locations.categories.view_title'))
        ->assertDontSee(__('locations.categories.translation_edit.save'))
        ->assertDontSee('wire:submit="saveCategory"', false);

    $component
        ->set('categoryName', 'Gekaapt')
        ->set('categoryAllowGpsLocation', true)
        ->set('selectedCategoryTeamIds', [$other->id])
        ->call('saveCategory')
        ->assertForbidden();

    Livewire::actingAs($employee)
        ->test(Index::class, ['section' => 'categories'])
        ->call('openEditCategory', $category->id)
        ->set('categoryPreviewLocale', 'en')
        ->set('categoryTranslationName', 'Hijacked')
        ->call('saveCategoryTranslationOverride')
        ->assertForbidden();

    $fresh = $category->fresh();
    expect($fresh->name)->toBe('Onderhoud')
        ->and((bool) $fresh->allow_gps_location)->toBeFalse()
        ->and($fresh->teams()->pluck('internal_teams.id')->toArray())->toBe([$team->id])
        ->and(CategoryTranslation::query()->where('category_id', $category->id)->where('name', 'Hijacked')->exists())->toBeFalse();
});

it('laat een admin een categorie verwijderen vanuit Categorieën', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $category = Category::factory()->create(['tenant_id' => $tenant->id, 'name' => 'TeVerwijderen']);

    Livewire::actingAs($admin)
        ->test(Index::class, ['section' => 'categories'])
        ->call('deleteCategory', $category->id)
        ->assertHasNoErrors();

    expect(Category::find($category->id))->toBeNull();
});

it('toont DDT alleen bij CIAO; GPS-coords bij CIAO of GPS-werkbezoeken', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $tenant->update([
        'has_time_module' => true,
        'presence_compliance_enabled' => false,
        'time_gps_visits' => false,
    ]);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('openCreate')
        ->assertDontSee('wire:model="locationFormDdt"', false)
        ->assertDontSee("latProperty: 'locationFormLatitude'", false)
        ->assertDontSee(__('locations.fields.coords_hint'), false);

    $tenant->update(['time_gps_visits' => true]);
    $admin->unsetRelation('tenant');

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('openCreate')
        ->assertDontSee('wire:model="locationFormDdt"', false)
        ->assertSee("latProperty: 'locationFormLatitude'", false)
        ->assertSee(__('locations.fields.maps_open'), false)
        ->assertSee(__('locations.fields.coords_hint'), false);

    $tenant->update([
        'time_gps_visits' => false,
        'presence_compliance_enabled' => true,
    ]);
    $admin->unsetRelation('tenant');

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('openCreate')
        ->assertSee('wire:model="locationFormDdt"', false)
        ->assertSee("latProperty: 'locationFormLatitude'", false)
        ->assertSee(__('locations.fields.coords_hint'), false);
});

it('vult locatie-GPS uit een Google Maps-paar', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $tenant->update([
        'has_time_module' => true,
        'time_gps_visits' => true,
    ]);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('openCreate')
        ->call('applyLocationGpsPair', '51.33616702303759, 3.2363064972080355')
        ->assertSet('locationFormLatitude', '51.33616702303759')
        ->assertSet('locationFormLongitude', '3.2363064972080355');
});

it('wist locatie-GPS bij een leeg coördinatenveld', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $tenant->update([
        'has_time_module' => true,
        'time_gps_visits' => true,
    ]);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('openCreate')
        ->set('locationFormLatitude', '51.05')
        ->set('locationFormLongitude', '3.73')
        ->call('applyLocationGpsPair', '')
        ->assertSet('locationFormLatitude', '')
        ->assertSet('locationFormLongitude', '');
});

it('negeert klembordtekst die geen GPS-paar is', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $tenant->update([
        'has_time_module' => true,
        'time_gps_visits' => true,
    ]);

    Livewire::actingAs($admin)
        ->test(Index::class)
        ->call('openCreate')
        ->set('locationFormLatitude', '51.05')
        ->set('locationFormLongitude', '3.73')
        ->call('applyLocationGpsPair', 'Kerkstraat 1')
        ->assertSet('locationFormLatitude', '51.05')
        ->assertSet('locationFormLongitude', '3.73');
});

it('vult unit-GPS uit een Google Maps-paar', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
    ]);

    Livewire::actingAs($admin)
        ->test(LocationShow::class, ['location' => $location])
        ->call('openEditUnit', $unit->id)
        ->call('applyUnitGpsPair', '51.05, 3.73')
        ->assertSet('unitLatitude', '51.05')
        ->assertSet('unitLongitude', '3.73');
});

it('verbergt de werkbezoek-pin in het unit-formulier zonder GPS-werkbezoeken', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $tenant->update([
        'has_time_module' => false,
        'time_gps_visits' => false,
    ]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'latitude' => null,
        'longitude' => null,
    ]);

    Livewire::actingAs($admin)
        ->test(LocationShow::class, ['location' => $location])
        ->call('openEditUnit', $unit->id)
        ->assertDontSee("latProperty: 'unitLatitude'", false);

    $tenant->update([
        'has_time_module' => true,
        'time_gps_visits' => true,
    ]);
    $admin->unsetRelation('tenant');

    Livewire::actingAs($admin)
        ->test(LocationShow::class, ['location' => $location])
        ->call('openEditUnit', $unit->id)
        ->assertSee("latProperty: 'unitLatitude'", false);
});

it('toont de werkbezoek-pin in het unit-formulier wanneer de unit er al een heeft', function () {
    [$tenant, $admin] = setupTenantAdminForLocations();
    $tenant->update([
        'has_time_module' => false,
        'time_gps_visits' => false,
    ]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'latitude' => 51.05,
        'longitude' => 3.73,
    ]);

    Livewire::actingAs($admin)
        ->test(LocationShow::class, ['location' => $location])
        ->call('openEditUnit', $unit->id)
        ->assertSee("latProperty: 'unitLatitude'", false);
});
