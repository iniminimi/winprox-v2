<?php

use App\Actions\Screens\EnsureUnitScreenAction;
use App\Models\Category;
use Illuminate\Support\Facades\Http;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Screen;
use App\Models\Tenant;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

ini_set('memory_limit', '512M');
ini_set('max_execution_time', '0');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response('', 200),
        ]);
    })
    ->in('Feature', 'Unit');

/**
 * Zorg dat issues/taken/kalender/locaties niet achter onboarding-banners blijven hangen.
 */
function seedTenantPastOnboarding(Tenant|int $tenant): void
{
    $tenantId = $tenant instanceof Tenant ? (int) $tenant->id : $tenant;

    if (InternalTeam::query()->where('tenant_id', $tenantId)->doesntExist()) {
        InternalTeam::factory()->create(['tenant_id' => $tenantId]);
    }

    if (Category::query()->where('tenant_id', $tenantId)->doesntExist()) {
        Category::factory()->create(['tenant_id' => $tenantId]);
    }

    $location = Location::query()->where('tenant_id', $tenantId)->first()
        ?? Location::factory()->create(['tenant_id' => $tenantId]);

    if (Unit::query()->where('tenant_id', $tenantId)->doesntExist()) {
        Unit::factory()->create([
            'tenant_id' => $tenantId,
            'location_id' => $location->id,
        ]);
    }

    if (ClockPoint::query()->where('tenant_id', $tenantId)->doesntExist()) {
        ClockPoint::factory()->create(['tenant_id' => $tenantId]);
    }
}

/**
 * Scherminstellingen (o.a. sense aanzetten) vragen een gekoppeld scherm.
 * Maakt het lokaalscherm aan en markeert het als gekoppeld.
 */
function linkUnitScreen(Unit $unit): Screen
{
    $screen = app(EnsureUnitScreenAction::class)->handle($unit, (int) $unit->tenant_id);
    $screen->forceFill(['paired_at' => now(), 'device_hint' => 'D1S-test'])->save();

    return $screen;
}

/**
 * @return list<string>
 */
function expectedTargetLocales(string $sourceLocale = 'nl'): array
{
    return array_values(array_filter(
        config('locales.supported', []),
        fn (string $locale) => $locale !== $sourceLocale,
    ));
}

/**
 * Opties voor een P-256-sleutel in tests. PHP op Windows vindt openssl.cnf niet
 * vanzelf; dan wijzen we het bestand naast php.exe aan. Op Linux is dit niet nodig.
 */
function testEcKeyOptions(): array
{
    $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
    $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
    if (is_file($cnf)) {
        $options['config'] = $cnf;
    }

    return $options;
}

/* Gedeelde helpers voor prikschermen en camera's (gebruikt in meerdere testbestanden). */

function displayTenant(): Tenant
{
    return Tenant::factory()->create(['has_time_module' => true]);
}

function displayPoint(Tenant $tenant): ClockPoint
{
    return ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
}

/** Koppelt een scherm aan het punt en geeft de device-token terug. */
function linkDisplay(ClockPoint $point): string
{
    $code = app(\App\Actions\Time\IssueClockDisplayPairingCodeAction::class)->handle($point, $point->tenant_id, null);
    $claim = app(\App\Actions\Time\SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', null);
    app(\App\Actions\Time\ConfirmClockDisplayClaimAction::class)->handle($claim, $point->tenant_id, null);

    return $claim->fresh()->issued_token;
}

/** Sleutelpaar zoals de camera het maakt: P-256, publieke sleutel als ongecomprimeerd punt. */
function cameraKeypair(): array
{
    $key = openssl_pkey_new(testEcKeyOptions());
    $ec = openssl_pkey_get_details($key)['ec'];
    $raw = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);

    return ['private' => $key, 'public' => base64_encode($raw)];
}

function cameraSign(array $pair, string $message): string
{
    openssl_sign($message, $signature, $pair['private'], OPENSSL_ALGO_SHA256);

    return base64_encode($signature);
}
