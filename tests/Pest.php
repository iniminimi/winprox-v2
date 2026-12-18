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
use App\Actions\Marketing\CreatePromoCampaignAction;
use App\Actions\Marketing\CreatePromoRecipientAction;
use App\Actions\Marketing\UpdatePromoCampaignAction;
use App\Data\Marketing\UpdatePromoCampaignData;
use App\Enums\PresenceComplianceScope;
use App\Livewire\Public\TimePortal;
use App\Models\EsgIndicator;
use App\Models\Issue;
use App\Models\PromoCampaignImport;
use App\Models\PromoCampaignTarget;
use App\Models\Task;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Illuminate\Encryption\Encrypter;
use Livewire\Livewire;
use Tests\TestCase;

ini_set('memory_limit', '512M');
ini_set('max_execution_time', '0');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response('', 200),
        ]);
        // PDF van het teamrooster niet bij elke roostertest renderen;
        // TeamRosterSheetPdfTest test die rechtstreeks.
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\PrerenderTeamRosterSheetPdfsJob::class]);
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

/**
 * Uitvoerder aangemeld op het prikportaal, zoals na echt aanmelden: geverifieerd,
 * onthouden op dit toestel én met een gekoppeld prik-toestel (toestelbeveiliging).
 */
function signInWorkerOnPortal(\App\Models\InternalTeam $team, \App\Models\Worker $worker): string
{
    $token = app(\App\Actions\Portal\AttachWorkerDeviceAction::class)->handle($worker)['device_token'];
    $device = $worker->devices()->where('device_token', $token)->firstOrFail();
    $worker->forceFill(['clock_device_id' => $device->id])->save();
    session([\App\Support\Portal\WorkerDeviceSession::DEVICE_TOKEN_SESSION => $token]);
    \App\Support\Portal\WorkerVerification::markVerified($team, $worker);
    \App\Support\Portal\WorkerDeviceSession::bindRememberedWorker($team, $worker);

    return $token;
}

/**
 * Tekst van het scherm zonder de paginahulp (venster met uitleg). De hulp noemt bewust
 * knoppen en woorden die op het scherm zelf verborgen kunnen zijn; "ziet dit niet"
 * moet het scherm testen, niet de hulp.
 */
function screenTextWithoutHelp(string $html): string
{
    $dom = new \DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    $xpath = new \DOMXPath($dom);
    foreach (iterator_to_array($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " wp-page-help ")]')) as $node) {
        $node->parentNode?->removeChild($node);
    }

    return (string) $dom->textContent;
}

/* Uit TimeScheduleTest.php (ook gebruikt in TimeGlideWindowTest en TimeGlidePlannedMinutesTest). */
function scheduleTenant(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'role' => User::ROLE_ADMIN,
    ]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    // Vaste, unieke naam: een willekeurige naam (O'Brien, "Hand") maakt
    // assertSee/assertDontSee onbetrouwbaar.
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_active' => true,
        'first_name' => 'Roosje',
        'last_name' => 'Zwartwerkpunt',
    ]);

    return [$tenant, $admin, $team, $worker];
}

/* Uit TimeAbsenceRequestTest.php (ook gebruikt in TimeGlidePlannedMinutesTest). */
function absenceTenant(): array
{
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-09-22 10:00:00'));

    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Poort Noord',
        'qr_token' => 'absence-clock-'.$tenant->id,
    ]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
        'is_active' => true,
    ]);
    $leaveType = \App\Models\ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'VL',
        'label' => 'Verlof',
        'kind' => \App\Enums\ShiftTypeKind::Leave,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);

    return [$tenant, $admin, $clockPoint, $worker, $leaveType];
}

/* Uit TimeScheduleTest.php (ook gebruikt in TimeGlideWindowTest). */
function scheduleWeekStart(): string
{
    return \Carbon\Carbon::parse('2026-09-14')->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString();
}

function scheduleCells(array $workers, string $weekStart, array $values = []): array
{
    $monday = \Carbon\Carbon::parse($weekStart)->startOfWeek(\Carbon\Carbon::MONDAY);
    $cells = [];
    foreach ($workers as $worker) {
        for ($i = 0; $i < 7; $i++) {
            $date = $monday->copy()->addDays($i)->toDateString();
            $cells[] = [
                'worker_id' => $worker->id,
                'date' => $date,
                'raw' => $values[$worker->id.':'.$date] ?? '',
            ];
        }
    }

    return $cells;
}

/* Uit TeamHubTest.php (ook gebruikt in andere testbestanden). */
/**
 * @return array{0: Tenant, 1: User}
 */
function tenantWithAdmin(): array
{
    $tenant = Tenant::factory()->create(['name' => 'Acme NV']);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    return [$tenant, $admin];
}

/* Uit TimeGpsWorkVisitsTest.php (ook gebruikt in andere testbestanden). */
function gpsVisitContext(bool $ciao = false): array
{
    $attrs = [
        'has_time_module' => true,
        'time_gps_visits' => true,
        'time_gps_visit_radius_meters' => 250,
    ];
    if ($ciao) {
        $attrs = array_merge($attrs, [
            'presence_compliance_enabled' => true,
            'presence_compliance_scope' => PresenceComplianceScope::CiaoCleaning->value,
            'enterprise_number' => '0123456789',
            'presence_rsz_client_id' => 'test-client',
            'presence_rsz_private_key' => "-----BEGIN PRIVATE KEY-----\nMIIEowIBAAKCAQEA0Z3VS5JJcds3xfn/ygWyF7PtvEj7pK8P0qK9nF0=\n-----END PRIVATE KEY-----",
        ]);
    }
    $tenant = Tenant::factory()->create($attrs);
    Tenancy::actAs($tenant->id);

    $location = Location::factory()->create([
        'tenant_id' => $tenant->id,
        'street' => 'Teststraat',
        'house_number' => '1',
        'postal_code' => '1000',
        'city' => 'Brussel',
        'contractual_relationship_reference' => $ciao ? '1Y1003SQ5VSSZ' : null,
    ]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
    ]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'ssin' => $ciao ? '90010100123' : null,
    ]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'latitude' => 51.05,
        'longitude' => 3.73,
        'is_active' => true,
        'name' => 'Gebouw A',
    ]);

    return [$tenant, $worker, $clockPoint, $location, $unit];
}

/* Uit TimeWorkDestinationsTest.php (ook gebruikt in andere testbestanden). */
function ensureTestEncryptionKey(): void
{
    if (filled((string) config('app.key'))) {
        return;
    }

    $raw = str_repeat('w', 32);
    config(['app.key' => 'base64:'.base64_encode($raw)]);
    app()->instance('encrypter', new Encrypter($raw, (string) config('app.cipher')));
}

/* Uit TimeRosterQrTest.php (ook gebruikt in andere testbestanden). */
function signInClockPointWorker($clockPoint, string $first, string $last, string $icon)
{
    return Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', $first)
        ->set('last_name', $last)
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', $icon)
        ->call('signInWithIcon');
}

/* Uit OpsHardwareInventoryTest.php (ook gebruikt in andere testbestanden). */
function opsSuperuser(): User
{
    return User::factory()->superuser()->create();
}

/* Uit PromoCampaignTest.php (ook gebruikt in andere testbestanden). */
/**
 * @return array{0: PromoCampaign, 1: PromoCampaignTarget}
 */
function promoCampaignReadyForEmail(User $superuser, string $excelEmail = 'gemeente@example.com'): array
{
    $recipient = app(CreatePromoRecipientAction::class)->handle('Testgemeente', null, (int) $superuser->id);
    $campaign = app(CreatePromoCampaignAction::class)->handle(
        slug: 'queue-test',
        name: 'Queue test',
        locale: 'nl',
        actorUserId: (int) $superuser->id,
    );

    app(UpdatePromoCampaignAction::class)->handle(
        campaign: $campaign,
        data: new UpdatePromoCampaignData(
            name: 'Queue test',
            locale: 'nl',
            letterBodyHtml: '<p>Brief {{name}}</p>',
            emailSubject: 'Test {{name}}',
            emailBodyHtml: '<p>Email {{name}}</p>',
            flowImagePath: null,
            youtubeUrl: null,
            columnMapping: null,
        ),
        actorUserId: (int) $superuser->id,
    );

    $import = PromoCampaignImport::query()->create([
        'promo_campaign_id' => $campaign->id,
        'original_filename' => 'test.xlsx',
        'row_count' => 1,
        'imported_by' => $superuser->id,
        'imported_at' => now(),
    ]);

    $docxFilename = 'test-brief.docx';
    $lettersDir = $campaign->fresh()->lettersDirectory();
    if (! is_dir($lettersDir)) {
        mkdir($lettersDir, 0755, true);
    }
    file_put_contents($lettersDir.DIRECTORY_SEPARATOR.$docxFilename, 'docx');

    $target = PromoCampaignTarget::query()->create([
        'promo_campaign_id' => $campaign->id,
        'promo_campaign_import_id' => $import->id,
        'promo_recipient_id' => $recipient->id,
        'name' => 'Testgemeente',
        'email' => $excelEmail,
        'street_address' => 'Straat 1',
        'postal_code' => '1000',
        'city' => 'Brussel',
        'docx_filename' => $docxFilename,
        'generated_at' => now(),
    ]);

    return [$campaign->fresh(), $target];
}

/* Uit EsgThresholdFollowUpTest.php (ook gebruikt in andere testbestanden). */
/**
 * @return array{
 *     tenant: Tenant,
 *     location: Location,
 *     unit: Unit,
 *     indicator: EsgIndicator,
 *     issue: Issue,
 *     task: Task,
 *     team: InternalTeam,
 * }
 */
function esgThresholdFixture(float $thresholdMax = 100.0): array
{
    $tenant = Tenant::factory()->create(['has_esg_module' => true]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Blok A']);
    $unit = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id, 'name' => 'Gasmeter']);
    $indicator = EsgIndicator::factory()->numeric('m3')->create([
        'tenant_id' => $tenant->id,
        'name' => 'Gas m3',
        'thresholds' => ['min' => 0, 'max' => $thresholdMax],
    ]);
    $issue = Issue::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'unit_id' => $unit->id,
        'esg_indicator_id' => $indicator->id,
        'is_recurring' => true,
        'approved_at' => now(),
    ]);
    $task = Task::factory()->create([
        'tenant_id' => $tenant->id,
        'issue_id' => $issue->id,
        'internal_team_id' => $team->id,
    ]);

    return compact('tenant', 'location', 'unit', 'indicator', 'issue', 'task', 'team');
}
