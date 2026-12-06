<?php

use App\Enums\PromoLanding;
use App\Http\Controllers\Auth\ConfirmUserEmailController;
use App\Http\Controllers\Auth\PasskeyLoginController;
use App\Http\Controllers\Auth\PasskeyRegistrationController;
use App\Http\Controllers\Auth\PhonePasskeyController;
use App\Http\Controllers\Auth\MicrosoftAuthController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\Backoffice\BackofficeHomescreenManifestController;
use App\Http\Controllers\Billing\StripeWebhookController;
use App\Http\Controllers\BriefingPrintController;
use App\Http\Controllers\ClockModelPageController;
use App\Http\Controllers\CameraCardFileController;
use App\Http\Controllers\CameraPhotoFileController;
use App\Http\Controllers\Customers\CustomerStatsExportController;
use App\Http\Controllers\Customers\CustomerStatsPrintController;
use App\Http\Controllers\EmailUnsubscribeController;
use App\Http\Controllers\Esg\EsgMeasurementExportController;
use App\Http\Controllers\Esg\EsgMeasurementPrintController;
use App\Http\Controllers\IndexNowKeyController;
use App\Http\Controllers\Issues\IssueExportController;
use App\Http\Controllers\Issues\IssuePrintController;
use App\Http\Controllers\LegalDocumentController;
use App\Http\Controllers\LlmsFullTxtController;
use App\Http\Controllers\LlmsTxtController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Locations\LocationQrPackDownloadController;
use App\Http\Controllers\Locations\UnitQrController;
use App\Http\Controllers\Locations\UnitQrPackDownloadController;
use App\Http\Controllers\Ops\OpsHomescreenManifestController;
use App\Http\Controllers\PhotoAlbum\UnitAlbumPhotoFileController;
use App\Http\Controllers\Portal\FieldSyncController;
use App\Http\Controllers\Portal\SaveWorkerPushSubscriptionController;
use App\Http\Controllers\Portal\WorkerPasskeyController;
use App\Http\Controllers\ProductDocumentController;
use App\Http\Controllers\PromoController;
use App\Http\Controllers\PromoEngageTrackController;
use App\Http\Controllers\PromoQrDownloadController;
use App\Http\Controllers\PromoRecipientQrDownloadController;
use App\Http\Controllers\PromoVideoTrackController;
use App\Http\Controllers\QrController;
use App\Http\Controllers\Reservations\ReservationExportController;
use App\Http\Controllers\Reservations\ReservationPrintController;
use App\Http\Controllers\RobotsTxtController;
use App\Http\Controllers\SectorLandingController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StopSupportViewController;
use App\Http\Controllers\Tasks\InspectionRoundTaskPrintController;
use App\Http\Controllers\Tasks\TaskExportController;
use App\Http\Controllers\Tasks\TaskPrintController;
use App\Http\Controllers\Team\TeamDocumentFileController;
use App\Http\Controllers\Subscription\TenantTimeArchiveDownloadController;
use App\Http\Controllers\TenantPurgeConfirmController;
use App\Http\Controllers\Time\AbsenceRequestPhotoFileController;
use App\Http\Controllers\Time\ClockPointHomescreenManifestController;
use App\Http\Controllers\Time\ClockPointQrController;
use App\Http\Controllers\Time\ClockPointQrPackDownloadController;
use App\Http\Controllers\Time\PresenceSubmissionExportController;
use App\Http\Controllers\Time\PresenceSubmissionPrintController;
use App\Http\Controllers\Time\RosterPrintController;
use App\Http\Controllers\Time\TenantHomescreenManifestController;
use App\Http\Controllers\Time\TimePortalHomeController;
use App\Http\Controllers\Time\WorkShiftExportController;
use App\Http\Controllers\Time\WorkShiftTimesheetPrintController;
use App\Http\Controllers\UiThemeController;
use App\Http\Controllers\UnitChecks\UnitCheckExportController;
use App\Http\Controllers\UnitChecks\UnitCheckPrintController;
use App\Http\Controllers\UnitMeasurements\UnitMeasurementExportController;
use App\Http\Controllers\UnitMeasurements\UnitMeasurementPrintController;
use App\Http\Controllers\UserDataExportController;
use App\Http\Controllers\WelcomeController;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\PhoneLogin;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Auth\VerifyEmailNotice;
use App\Livewire\Customers\Index as CustomersIndex;
use App\Livewire\Customers\Stats as CustomersStats;
use App\Livewire\Dashboard;
use App\Livewire\Esg\Dashboard as EsgDashboard;
use App\Livewire\Esg\IndicatorsIndex as EsgIndicatorsIndex;
use App\Livewire\Esg\MeasurementsIndex as EsgMeasurementsIndex;
use App\Livewire\Esg\PointHistory as EsgPointHistory;
use App\Livewire\Iot\Index as IotIndex;
use App\Livewire\Cameras\Images as CameraImages;
use App\Livewire\Cameras\Show as CameraShow;
use App\Http\Controllers\Sense\SenseReadingExportController;
use App\Http\Controllers\Sense\SenseReadingPrintController;
use App\Livewire\Screens\Pair as ScreenPair;
use App\Livewire\Sense\Readings as SenseReadings;
use App\Livewire\Issues\Index as IssueIndex;
use App\Livewire\Issues\Show as IssueShow;
use App\Livewire\Locations\Index as LocationIndex;
use App\Livewire\Locations\Show as LocationShow;
use App\Livewire\Pages\About;
use App\Livewire\Pages\Activity;
use App\Livewire\Pages\ApiDocumentation;
use App\Livewire\Pages\ApiSettings;
use App\Livewire\Pages\ArticleTijdsregistratie2027;
use App\Livewire\Pages\Calendar;
use App\Livewire\Pages\CheckListsIndex;
use App\Livewire\Pages\CheckmateManualIndex;
use App\Livewire\Pages\Contact;
use App\Livewire\Pages\Demo;
use App\Livewire\Pages\Faq;
use App\Livewire\Pages\FeaturePage;
use App\Livewire\Pages\Health;
use App\Livewire\Pages\Legal;
use App\Livewire\Pages\ManualHub;
use App\Livewire\Pages\ManualIndex;
use App\Livewire\Pages\PhotoAlbumIndex;
use App\Livewire\Pages\Pricing;
use App\Livewire\Pages\PublicFaq;
use App\Livewire\Pages\ReservationsIndex;
use App\Livewire\Pages\Settings;
use App\Livewire\Pages\Subscription;
use App\Livewire\Pages\Team;
use App\Livewire\Pages\TeamleaderManualIndex;
use App\Livewire\Pages\UnitChecksIndex;
use App\Livewire\Pages\CamerasIndex;
use App\Livewire\Pages\UnitsIndex;
use App\Livewire\Pages\WhatsNew;
use App\Livewire\Pages\WorkerManualIndex;
use App\Livewire\Pages\WorkersIndex;
use App\Livewire\Platform\Audit as PlatformAudit;
use App\Livewire\Platform\ContactMessages;
use App\Livewire\Platform\Dashboard as PlatformDashboard;
use App\Livewire\Platform\Devices as PlatformDevices;
use App\Livewire\Platform\EmailUnsubscribes;
use App\Livewire\Platform\Help as PlatformHelp;
use App\Livewire\Platform\ManualScreenshots as PlatformManualScreenshots;
use App\Livewire\Platform\PromoCampaignEdit;
use App\Livewire\Platform\PromoCampaigns;
use App\Livewire\Platform\PromoRecipients as PlatformPromoRecipients;
use App\Livewire\Platform\QrConnect;
use App\Livewire\Platform\Tenants as PlatformTenants;
use App\Livewire\Platform\TranslationSync as PlatformTranslationSync;
use App\Livewire\Platform\Users as PlatformUsers;
use App\Livewire\Public\ConfirmQrReportEmail;
use App\Livewire\Public\OpsPortal;
use App\Livewire\Public\ReservationConfirm;
use App\Livewire\Public\ReservationManage;
use App\Livewire\Public\TimePortal;
use App\Livewire\Public\UnassignedQrPortal;
use App\Livewire\Public\UnitPortal;
use App\Livewire\Tasks\Index as TaskIndex;
use App\Livewire\Tasks\Show as TaskShow;
use App\Livewire\Time\AbsenceRequestsIndex;
use App\Livewire\Time\AlarmsIndex;
use App\Livewire\Time\ClockDisplayPair;
use App\Livewire\Time\ClockPointsIndex;
use App\Livewire\Time\HolidaysIndex;
use App\Livewire\Time\OvertimeIndex;
use App\Livewire\Time\PresenceIndex;
use App\Livewire\Time\PresenceSubmissionsIndex;
use App\Livewire\Time\RosterIndex;
use App\Livewire\Time\ShiftsIndex;
use App\Livewire\Time\ShiftTypesIndex;
use App\Livewire\Time\StaffingIndex;
use App\Livewire\UnitMeasurements\MeasurementsIndex as UnitMeasurementsIndex;
use App\Livewire\WorkVisits\WorkVisitsIndex;
use App\Support\Marketing\MarketingDomain;
use App\Support\Marketing\StatelessPublicWeb;
use App\Support\Platform\SupportTenantContext;
use App\Support\ResolveAppLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

$localePattern = implode('|', config('locales.supported', ['nl']));

Route::get('/welcome-1995', function () {
    return response()
        ->view('welcome-1995')
        ->header('X-Robots-Tag', 'noindex, nofollow');
})->name('welcome.classic');

Route::withoutMiddleware(StatelessPublicWeb::sessionCookieMiddleware())->group(function () {
    Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
    Route::get('/robots.txt', RobotsTxtController::class)->name('robots');
    Route::get('/llms.txt', LlmsTxtController::class)->name('llms.txt');
    Route::get('/llms-full.txt', LlmsFullTxtController::class)->name('llms.full');
});

$indexNowKey = trim((string) config('indexnow.key', ''));
if ($indexNowKey !== '' && preg_match('/^[a-f0-9]{8,128}$/i', $indexNowKey)) {
    Route::get('/'.$indexNowKey.'.txt', IndexNowKeyController::class)->name('indexnow.key');
}

Route::get('/locale/{locale}', LocaleController::class)->name('locale.switch');

Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

Route::get('/q/{token}', QrController::class)->middleware('worker.phone')->name('qr.scan');

Route::get('/e/{token}', ConfirmUserEmailController::class)
    ->middleware('throttle:20,1')
    ->where('token', '[0-9]{8}')
    ->name('verification.start');
Route::get('/issues/{token}', function (string $token) {
    return redirect()->route('verification.start', ['token' => $token], 301);
})->where('token', '[0-9]{8}');
Route::get('/dashboard/{token}', function (string $token) {
    return redirect()->route('verification.start', ['token' => $token], 301);
})->where('token', '[0-9]{8}');
Route::get('/welkom/{token}', function (string $token) {
    return redirect()->route('verification.start', ['token' => $token], 301);
})->where('token', '[0-9]{8}');
Route::get('/start/{token}', ConfirmUserEmailController::class)
    ->middleware('throttle:20,1')
    ->where('token', '[a-z0-9]{20,64}')
    ->name('verification.start.legacy');

Route::get('/melden/e/{token}', ConfirmQrReportEmail::class)
    ->where('token', '[a-z0-9]{20,64}')
    ->name('public.qr-report-email-confirm');
Route::redirect('/melden/bevestig-email/{token}', '/melden/e/{token}', 301);
Route::get('/melden/{token}', UnitPortal::class)->middleware('worker.phone')->name('public.unit-portal');
Route::post('/portal/push-subscription', SaveWorkerPushSubscriptionController::class)
    ->middleware('throttle:20,1')
    ->name('public.time-portal.push-subscription');
Route::post('/portal/field-sync', FieldSyncController::class)
    ->middleware('throttle:60,1')
    ->name('portal.field-sync');
Route::get('/melden/onbekend/{token}', UnassignedQrPortal::class)->middleware('worker.phone')->name('public.unassigned-qr-portal');
Route::get('/reservations/confirm/{token}', ReservationConfirm::class)->name('reservations.confirm');
Route::get('/reservations/manage/{token}', ReservationManage::class)->name('reservations.manage');

Route::get('/backoffice/manifest.webmanifest', BackofficeHomescreenManifestController::class)
    ->name('backoffice.manifest');
Route::get('/time-portal/{tenant}/manifest.webmanifest', TenantHomescreenManifestController::class)
    ->whereNumber('tenant')
    ->name('public.time-portal.tenant.manifest');
Route::get('/time-portal/{tenant}', TimePortalHomeController::class)
    ->whereNumber('tenant')
    ->middleware('worker.phone')
    ->name('public.time-portal.home');
Route::get('/time/{token}/manifest.webmanifest', ClockPointHomescreenManifestController::class)
    ->where('token', '[a-z0-9]{20,64}')
    ->name('public.time-portal.manifest');
Route::get('/cp/{token}/manifest.webmanifest', ClockPointHomescreenManifestController::class)
    ->where('token', '[a-z0-9]{20,64}')
    ->name('public.time-portal.cp.manifest');
Route::post('/time-portal/{tenant}/passkey/register-options', [WorkerPasskeyController::class, 'registerOptions'])
    ->whereNumber('tenant')
    ->middleware('throttle:30,1')
    ->name('public.time-portal.passkey.register-options');
Route::post('/time-portal/{tenant}/passkey/register', [WorkerPasskeyController::class, 'register'])
    ->whereNumber('tenant')
    ->middleware('throttle:30,1')
    ->name('public.time-portal.passkey.register');
Route::post('/time-portal/{tenant}/passkey/assert-options', [WorkerPasskeyController::class, 'assertOptions'])
    ->whereNumber('tenant')
    ->middleware('throttle:30,1')
    ->name('public.time-portal.passkey.assert-options');
Route::post('/time-portal/{tenant}/passkey/assert', [WorkerPasskeyController::class, 'assert'])
    ->whereNumber('tenant')
    ->middleware('throttle:20,1')
    ->name('public.time-portal.passkey.assert');
Route::get('/time/{token}', TimePortal::class)
    ->where('token', '[a-z0-9]{20,64}')
    ->middleware('worker.phone')
    ->name('public.time-portal');
// Short neutral path for e-mail links (same portal; avoids /time/{long-token} phishing score).
Route::get('/cp/{token}', TimePortal::class)
    ->where('token', '[a-z0-9]{20,64}')
    ->middleware('worker.phone')
    ->name('public.time-portal.cp');
Route::get('/ops/manifest.webmanifest', OpsHomescreenManifestController::class)
    ->name('public.ops.manifest');
// /ops/home = canonieke PWA-start (scope /ops/); /ops blijft een korte alias.
Route::get('/ops/home', OpsPortal::class)
    ->name('public.ops');
Route::get('/ops', function () {
    return redirect()->route('public.ops');
});
Route::get('/ops/{token}', OpsPortal::class)
    ->where('token', '[a-z0-9]{20,64}')
    ->name('public.ops-portal');
Route::get('/absence-photos/{photo}', AbsenceRequestPhotoFileController::class)
    ->whereNumber('photo')
    ->middleware('throttle:60,1')
    ->name('absence-photos.file');
Route::get('/team-documents/{teamDocument}/file', TeamDocumentFileController::class)
    ->whereNumber('teamDocument')
    ->middleware('throttle:60,1')
    ->name('team-documents.file');

Route::get('/u/{token}', [EmailUnsubscribeController::class, 'confirm'])
    ->where('token', '[0-9]{8}')
    ->middleware('throttle:20,1')
    ->name('email.unsubscribe');

Route::get('/email/unsubscribe', [EmailUnsubscribeController::class, 'confirmLegacy'])
    ->middleware('signed')
    ->name('email.unsubscribe.legacy');

Route::get('/email/resubscribe', [EmailUnsubscribeController::class, 'resubscribe'])
    ->middleware('signed')
    ->name('email.resubscribe');

/*
|--------------------------------------------------------------------------
| Marketing (unieke URL per taal) + legacy redirects zonder locale-prefix
|--------------------------------------------------------------------------
*/

$redirectToLocalized = static function (string $routeName) {
    return static function (Request $request) use ($routeName) {
        $supported = config('locales.supported', []);
        $locale = null;
        $lang = $request->query('lang');
        if (is_string($lang)) {
            $lang = strtolower(trim($lang));
            if (in_array($lang, $supported, true)) {
                $locale = $lang;
            }
        }
        $locale ??= ResolveAppLocale::resolve($request);

        $query = $request->query();
        unset($query['lang']);

        return redirect()->route($routeName, array_merge($query, ['locale' => $locale]), 301);
    };
};

Route::get('/', function () {
    if (Auth::check() && ! MarketingDomain::isLiveMarketRequest(request())) {
        $user = Auth::user();
        if ($user->is_superuser && $user->tenant_id === null && ! SupportTenantContext::isActive()) {
            return redirect()->route('platform.tenants');
        }

        return redirect()->route('dashboard');
    }

    $locale = ResolveAppLocale::resolve(request());

    return redirect()->route('welcome', ['locale' => $locale], 302);
})->name('home');

Route::get('/promo', $redirectToLocalized('promo'));
foreach (PromoLanding::cases() as $landing) {
    Route::get('/'.$landing->value, $redirectToLocalized($landing->routeName()));
}
Route::get('/prikklok/sense', $redirectToLocalized('clock.sense'));
Route::get('/prikklok/trace', $redirectToLocalized('clock.trace'));

// V1-legacy URL's die Google nog crawlt: 301 naar de opvolger i.p.v. 404.
foreach (config('legal.documents', []) as $legalDoc => $legalMeta) {
    Route::get('/'.$legalDoc, $redirectToLocalized($legalMeta['route']));
}
Route::get('/real_estate', $redirectToLocalized('realestate'));
Route::get('/vastgoed', $redirectToLocalized('realestate'));
Route::get('/facility', $redirectToLocalized('features.facility'));
Route::get('/comparison', $redirectToLocalized('welcome'));
Route::get('/demo/{path?}', $redirectToLocalized('demo'))->where('path', '.*');
Route::redirect('/report/{token}', '/melden/{token}', 301);
Route::redirect('/facility/report/{token}', '/melden/{token}', 301);
Route::get('/pricing', $redirectToLocalized('pricing'));
Route::get('/contact', $redirectToLocalized('contact.index'));
Route::get('/about', $redirectToLocalized('about'));
Route::get('/tijdsregistratie-2027', $redirectToLocalized('article.tijdsregistratie-2027'));
Route::get('/api', $redirectToLocalized('product.api_webhooks'));
Route::get('/features/facility', $redirectToLocalized('features.facility'));
Route::get('/features/time', $redirectToLocalized('features.time'));
Route::get('/features/esg', $redirectToLocalized('features.esg'));
Route::get('/features/iot', $redirectToLocalized('features.iot'));
Route::get('/features/qr-portals', $redirectToLocalized('features.qr'));

Route::withoutMiddleware(StatelessPublicWeb::sessionCookieMiddleware())->group(function () use ($redirectToLocalized) {
    foreach (config('legal.documents', []) as $legalDoc => $legalMeta) {
        Route::get("/legal/{$legalDoc}", $redirectToLocalized($legalMeta['route']));
        Route::get("/legal/{$legalDoc}.md", $redirectToLocalized($legalMeta['route'].'.md'));
    }

    foreach (config('product_docs.documents', []) as $productDoc => $productMeta) {
        Route::get("/docs/{$productDoc}", $redirectToLocalized($productMeta['route']));
        Route::get("/docs/{$productDoc}.md", $redirectToLocalized($productMeta['route'].'.md'));
    }
});

Route::prefix('{locale}')
    ->where(['locale' => $localePattern])
    ->group(function () {
        Route::get('/', WelcomeController::class)->name('welcome');

        Route::get('/contact', Contact::class)->middleware('promo.follow')->name('contact.index');
        Route::get('/demo', Demo::class)->middleware('promo.follow')->name('demo');
        Route::get('/pricing', Pricing::class)->middleware('promo.follow')->name('pricing');
        Route::get('/faq', PublicFaq::class)->middleware('promo.follow')->name('faq.public');
        Route::get('/about', About::class)->middleware('promo.follow')->name('about');
        Route::get('/tijdsregistratie-2027', ArticleTijdsregistratie2027::class)
            ->middleware('promo.follow')
            ->name('article.tijdsregistratie-2027');
        Route::get('/api', function (string $locale) {
            return redirect()->route('product.api_webhooks', ['locale' => $locale], 301);
        });
        Route::get('/features/facility', FeaturePage::class)->middleware('promo.follow')->name('features.facility');
        Route::get('/features/time', FeaturePage::class)->middleware('promo.follow')->name('features.time');
        Route::get('/features/esg', FeaturePage::class)->middleware('promo.follow')->name('features.esg');
        Route::get('/features/iot', FeaturePage::class)->middleware('promo.follow')->name('features.iot');
        Route::get('/features/qr-portals', FeaturePage::class)->middleware('promo.follow')->name('features.qr');
        Route::get('/promo', [PromoController::class, 'show'])->name('promo');
        foreach (PromoLanding::cases() as $landing) {
            Route::get('/'.$landing->value, [SectorLandingController::class, 'show'])->name($landing->routeName());
        }
        Route::get('/prikklok/sense', [ClockModelPageController::class, 'show'])->name('clock.sense');
        Route::get('/prikklok/trace', [ClockModelPageController::class, 'show'])->name('clock.trace');

        Route::withoutMiddleware(StatelessPublicWeb::sessionCookieMiddleware())->group(function () {
            foreach (config('legal.documents', []) as $legalDoc => $legalMeta) {
                Route::get("/legal/{$legalDoc}", function () use ($legalDoc) {
                    return app(LegalDocumentController::class)->show(request(), $legalDoc);
                })->name($legalMeta['route']);
                Route::get("/legal/{$legalDoc}.md", function () use ($legalDoc) {
                    return app(LegalDocumentController::class)->markdown(request(), $legalDoc);
                })->name($legalMeta['route'].'.md');
            }

            foreach (config('product_docs.documents', []) as $productDoc => $productMeta) {
                Route::get("/docs/{$productDoc}", function () use ($productDoc) {
                    return app(ProductDocumentController::class)->show(request(), $productDoc);
                })->name($productMeta['route']);
                Route::get("/docs/{$productDoc}.md", function () use ($productDoc) {
                    return app(ProductDocumentController::class)->markdown(request(), $productDoc);
                })->name($productMeta['route'].'.md');
            }
        });
    });

Route::post('/promo/track/video', PromoVideoTrackController::class)
    ->middleware('throttle:60,1')
    ->name('promo.track.video');
Route::post('/promo/track/engage', PromoEngageTrackController::class)
    ->middleware('throttle:60,1')
    ->name('promo.track.engage');

Route::middleware('backoffice.desktop')->group(function () {
    Route::get('/login/phone/{token}', PhoneLogin::class)->name('login.phone');
    Route::post('/login/phone/{token}/password', [PhonePasskeyController::class, 'password'])->name('login.phone.password');
    Route::post('/login/phone/{token}/assert-options', [PhonePasskeyController::class, 'assertOptions'])->name('login.phone.assert-options');
    Route::post('/login/phone/{token}/assert', [PhonePasskeyController::class, 'assert'])->name('login.phone.assert');
    Route::post('/login/phone/{token}/register-options', [PhonePasskeyController::class, 'registerOptions'])->name('login.phone.register-options');
    Route::post('/login/phone/{token}/register', [PhonePasskeyController::class, 'register'])->name('login.phone.register');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', Login::class)->middleware('backoffice.desktop')->name('login');
    Route::post('/login/passkey/options', [PasskeyLoginController::class, 'options'])
        ->middleware(['backoffice.desktop', 'throttle:60,1'])
        ->name('login.passkey.options');
    Route::post('/login/passkey', [PasskeyLoginController::class, 'login'])
        ->middleware(['backoffice.desktop', 'throttle:60,1'])
        ->name('login.passkey');
    Route::get('/register', Register::class)->middleware(['promo.follow', 'backoffice.desktop'])->name('register');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
    Route::get('/auth/microsoft/redirect', [MicrosoftAuthController::class, 'redirect'])->middleware('backoffice.desktop')->name('auth.microsoft.redirect');
    Route::get('/auth/microsoft/callback', [MicrosoftAuthController::class, 'callback'])->middleware('backoffice.desktop')->name('auth.microsoft.callback');
});

Route::match(['POST', 'OPTIONS'], '/platform/usb-flash/detect', [\App\Http\Controllers\Platform\LocalUsbFlashController::class, 'detect'])
    ->middleware('usb.flash')
    ->name('platform.usb-flash.detect');
Route::match(['POST', 'OPTIONS'], '/platform/usb-flash/run', [\App\Http\Controllers\Platform\LocalUsbFlashController::class, 'run'])
    ->middleware('usb.flash')
    ->name('platform.usb-flash.run');
Route::match(['POST', 'OPTIONS'], '/platform/usb-flash/progress', [\App\Http\Controllers\Platform\LocalUsbFlashController::class, 'progress'])
    ->middleware('usb.flash')
    ->name('platform.usb-flash.progress');

Route::middleware(['auth', 'backoffice.desktop'])->group(function () {
    Route::get('/ui-theme/{theme}', UiThemeController::class)->name('ui-theme.switch');
    Route::post('/passkeys/options', [PasskeyRegistrationController::class, 'options'])
        ->middleware('throttle:30,1')
        ->name('passkeys.options');
    Route::post('/passkeys', [PasskeyRegistrationController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('passkeys.store');

    Route::get('/email/verify', VerifyEmailNotice::class)->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)
        ->middleware('signed')
        ->name('verification.verify');

    Route::get('/platform', PlatformDashboard::class)
        ->middleware('superuser')
        ->name('platform.dashboard');
    Route::get('/platform/tenants', PlatformTenants::class)
        ->middleware('superuser')
        ->name('platform.tenants');
    Route::post('/platform/support/stop', StopSupportViewController::class)
        ->middleware('superuser')
        ->name('platform.support.stop');
    Route::get('/platform/users', PlatformUsers::class)
        ->middleware('superuser')
        ->name('platform.users');
    Route::get('/platform/devices', PlatformDevices::class)
        ->middleware('superuser')
        ->name('platform.devices');
    Route::get('/platform/devices/card/{file}', CameraCardFileController::class)
        ->middleware('superuser')
        ->name('platform.camera-card.show');
    Route::get('/platform/audit', PlatformAudit::class)
        ->middleware('superuser')
        ->name('platform.audit');
    Route::get('/platform/help', PlatformHelp::class)
        ->middleware('superuser')
        ->name('platform.help');
    Route::get('/platform/email-unsubscribes', EmailUnsubscribes::class)
        ->middleware('superuser')
        ->name('platform.email-unsubscribes');
    Route::get('/platform/contact-messages', ContactMessages::class)
        ->middleware('superuser')
        ->name('platform.contact-messages');
    Route::get('/platform/screenshots', PlatformManualScreenshots::class)
        ->middleware('superuser')
        ->name('platform.screenshots');
    Route::get('/platform/translations', PlatformTranslationSync::class)
        ->middleware('superuser')
        ->name('platform.translations');

    Route::get('/platform/promo-qr/download', PromoQrDownloadController::class)
        ->middleware('superuser')
        ->name('platform.promo-qr.download');

    Route::get('/platform/promo-campaigns', PromoCampaigns::class)
        ->middleware('superuser')
        ->name('platform.promo-campaigns');

    Route::get('/platform/promo-campaigns/{promoCampaign}', PromoCampaignEdit::class)
        ->middleware('superuser')
        ->name('platform.promo-campaigns.edit');

    Route::get('/platform/promo-recipients', PlatformPromoRecipients::class)
        ->middleware('superuser')
        ->name('platform.promo-recipients');

    Route::get('/platform/promo-recipients/{promoRecipient}/qr', PromoRecipientQrDownloadController::class)
        ->middleware('superuser')
        ->name('platform.promo-recipients.qr');

    Route::get('/faq', Faq::class)->name('faq.index');
    Route::get('/nieuw', WhatsNew::class)->name('whats-new.index');
    Route::get('/legal', Legal::class)->name('legal.index');
    Route::get('/manual', ManualHub::class)->name('manual.hub');
    Route::get('/manual/general', ManualIndex::class)->name('manual.general');
    Route::get('/manual/workers', WorkerManualIndex::class)->name('manual.workers');
    Route::get('/manual/teamleaders', TeamleaderManualIndex::class)->name('manual.teamleaders');
    Route::get('/manual/checkmate', CheckmateManualIndex::class)->name('manual.checkmate');
    Route::get('/account/data-export', UserDataExportController::class)->name('account.data-export');
    Route::get('/subscription/purge/confirm/{purgeRequest}/{token}', TenantPurgeConfirmController::class)
        ->name('subscription.purge.confirm');

    Route::middleware(['support.tenant', 'checkmate.allowed'])->group(function () {
        Route::get('/dashboard', Dashboard::class)->name('dashboard');
        Route::get('/health', Health::class)->name('health.index');

        Route::get('/issues', IssueIndex::class)->name('issues.index');
        Route::get('/issues/export', IssueExportController::class)->name('issues.export');
        Route::get('/issues/print', IssuePrintController::class)->name('issues.print');
        Route::get('/issues/create', fn () => redirect()->route('issues.index', ['create' => 1]))->name('issues.create');
        Route::get('/issues/{issue}', IssueShow::class)->name('issues.show');

        Route::get('/klanten', CustomersIndex::class)->name('customers.index');
        Route::get('/klanten/{customer}/statistieken', CustomersStats::class)->name('customers.stats');
        Route::get('/klanten/{customer}/statistieken/export', CustomerStatsExportController::class)->name('customers.stats.export');
        Route::get('/klanten/{customer}/statistieken/print', CustomerStatsPrintController::class)->name('customers.stats.print');
        Route::get('/locations', LocationIndex::class)->name('locations.index');
        Route::get('/locations/{location}', LocationShow::class)->name('locations.show');
        Route::get('/locations/{location}/qr-pack', LocationQrPackDownloadController::class)->name('locations.qr-pack');
        Route::get('/units', UnitsIndex::class)->name('units.index');
        Route::get('/cameras', CamerasIndex::class)->name('cameras.index');
        Route::get('/cameras/{camera}/images', CameraImages::class)->name('cameras.images');
            Route::get('/units/{unit}/screen', ScreenPair::class)->name('screens.pair');
            Route::get('/units/{unit}/screen/readings', SenseReadings::class)->name('screens.sense');
            Route::get('/units/{unit}/screen/readings/export', SenseReadingExportController::class)->name('screens.sense.export');
            Route::get('/units/{unit}/screen/readings/print', SenseReadingPrintController::class)->name('screens.sense.print');
            Route::get('/units/{unit}/camera', CameraShow::class)->name('cameras.show');
            Route::get('/cameras/photos/{photo}', CameraPhotoFileController::class)->name('cameras.photos.show');
        Route::get('/units/{unit}/qr', UnitQrController::class)->name('units.qr');
        Route::get('/units/{unit}/qr-pack', UnitQrPackDownloadController::class)->name('units.qr-pack');
        Route::get('/briefing/print', BriefingPrintController::class)->name('briefing.print');
        Route::get('/tasks', TaskIndex::class)->name('tasks.index');
        Route::get('/tasks/export', TaskExportController::class)->name('tasks.export');
        Route::get('/tasks/print', TaskPrintController::class)->name('tasks.print');
        Route::get('/tasks/{task}/round-print', InspectionRoundTaskPrintController::class)->name('tasks.round-print');
        Route::get('/tasks/{task}', TaskShow::class)->name('tasks.show');
        Route::get('/calendar', Calendar::class)->name('calendar.index');
        Route::get('/reservations', ReservationsIndex::class)->name('reservations.index');
        Route::get('/reservations/export', ReservationExportController::class)->name('reservations.export');
        Route::get('/reservations/print', ReservationPrintController::class)->name('reservations.print');
        Route::get('/unit-checks', UnitChecksIndex::class)->name('unit-checks.index');
        Route::get('/unit-checks/export', UnitCheckExportController::class)->name('unit-checks.export');
        Route::get('/unit-checks/print', UnitCheckPrintController::class)->name('unit-checks.print');
        Route::get('/photo-album', PhotoAlbumIndex::class)->name('photo-album.index');
        Route::get('/photo-album/photos/{photo}', UnitAlbumPhotoFileController::class)->name('photo-album.photos.show');
        Route::get('/checklists', CheckListsIndex::class)->name('checklists.index');
        Route::get('/unit-measurements', UnitMeasurementsIndex::class)->name('unit-measurements.index');
        Route::get('/work-visits', WorkVisitsIndex::class)->name('work-visits.index');
        Route::get('/unit-measurements/export', UnitMeasurementExportController::class)->name('unit-measurements.export');
        Route::get('/unit-measurements/print', UnitMeasurementPrintController::class)->name('unit-measurements.print');
        Route::get('/unit-measurements/fields', fn () => redirect()->route('unit-measurements.index'))
            ->name('unit-measurements.fields.index');
        Route::get('/unit-measurements/history', fn () => redirect()->route('unit-measurements.index'))
            ->name('unit-measurements.history');
        Route::get('/esg', EsgDashboard::class)->name('esg.dashboard');
        Route::get('/esg/indicators', EsgIndicatorsIndex::class)->name('esg.indicators.index');
        Route::get('/esg/measurements', EsgMeasurementsIndex::class)->name('esg.measurements.index');
        Route::get('/esg/measurements/export', EsgMeasurementExportController::class)->name('esg.measurements.export');
        Route::get('/esg/measurements/print', EsgMeasurementPrintController::class)->name('esg.measurements.print');
        Route::get('/esg/point', EsgPointHistory::class)->name('esg.point.history');
        Route::get('/iot', IotIndex::class)->name('iot.index');
        Route::get('/time/presence', PresenceIndex::class)->name('time.presence.index');
        Route::middleware('time.roster')->group(function () {
            Route::get('/time/schedule', RosterIndex::class)->name('time.schedule.index');
            Route::get('/time/schedule/print', RosterPrintController::class)->name('time.schedule.print');
            Route::get('/time/absence-requests', AbsenceRequestsIndex::class)->name('time.absence-requests.index');
            Route::get('/time/shift-types', ShiftTypesIndex::class)->name('time.shift-types.index');
            Route::get('/time/holidays', HolidaysIndex::class)->name('time.holidays.index');
            Route::get('/time/staffing', StaffingIndex::class)->name('time.staffing.index');
            Route::get('/time/overtime', OvertimeIndex::class)->name('time.overtime.index');
        });
        Route::get('/time/alarms', AlarmsIndex::class)->name('time.alarms.index');
        Route::get('/time/shifts', ShiftsIndex::class)->name('time.shifts.index');
        Route::get('/time/ciao', PresenceSubmissionsIndex::class)->name('time.ciao.index');
        Route::get('/time/ciao/export', PresenceSubmissionExportController::class)->name('time.ciao.export');
        Route::get('/time/ciao/print', PresenceSubmissionPrintController::class)->name('time.ciao.print');
        Route::get('/time/shifts/export', WorkShiftExportController::class)->name('time.shifts.export');
        Route::get('/time/shifts/print', WorkShiftTimesheetPrintController::class)->name('time.shifts.print');
        Route::get('/time/clock-points', ClockPointsIndex::class)->name('time.clock-points.index');
        Route::get('/time/clock-points/{clockPoint}/qr', ClockPointQrController::class)->name('time.clock-points.qr');
        Route::get('/time/clock-points/{clockPoint}/qr-pack', ClockPointQrPackDownloadController::class)->name('time.clock-points.qr-pack');
        // Klokscherm-koppeling: eigen naamruimte zodat Checkmate (whitelist
        // op routenaam) schermbeheer NIET mee krijgt met time.clock-points.*.
        Route::get('/time/clock-points/{clockPoint}/display', ClockDisplayPair::class)->name('time.clock-displays.pair');
        Route::get('/time/clock-points/{clockPoint}/display/readings', SenseReadings::class)->name('time.clock-displays.sense');
        Route::get('/time/clock-points/{clockPoint}/display/readings/export', SenseReadingExportController::class)->name('time.clock-displays.sense.export');
        Route::get('/time/clock-points/{clockPoint}/display/readings/print', SenseReadingPrintController::class)->name('time.clock-displays.sense.print');
        Route::get('/team', Team::class)->name('team.index');
        Route::get('/team/{internalTeam}', Team::class)->name('team.show');
        Route::get('/workers', WorkersIndex::class)->name('workers.index');
        Route::get('/settings', Settings::class)->name('settings.index');
        Route::get('/settings/api', ApiSettings::class)->name('settings.api');
        Route::get('/settings/api/docs', ApiDocumentation::class)->name('settings.api.docs');
        Route::get('/settings/api/docs/{file}', ApiDocumentation::class)->name('settings.api.docs.show');
        Route::get('/subscription', Subscription::class)->name('subscription.index');
        Route::get('/subscription/time-archives/{archive}', TenantTimeArchiveDownloadController::class)
            ->name('subscription.time-archives.download');
        Route::get('/activity', Activity::class)->name('activity.index');
        Route::get('/qr/connect/{token}', QrConnect::class)->name('qr.connect');
    });

    Route::post('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('login');
    })->name('logout');
});

/*
|--------------------------------------------------------------------------
| SuperUser Email Unsubscribe Management (OPERATIONAL - Override approved)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'superuser'])->group(function () {
    Route::get('/admin/email-unsubscribes', function () {
        return redirect()->route('platform.email-unsubscribes');
    })->name('admin.email-unsubscribes.index');
});
