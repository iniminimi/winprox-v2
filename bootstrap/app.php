<?php

use App\Http\Middleware\ApplySupportTenantContext;
use App\Actions\Errors\SendErrorAlertAction;
use App\Support\Errors\ErrorReference;
use App\Support\ResolveAppLocale;
use App\Http\Middleware\AuthenticateCamera;
use App\Http\Middleware\AuthenticateClockDisplay;
use App\Http\Middleware\AuthenticateIotGateway;
use App\Http\Middleware\AuthenticateSensePoint;
use App\Http\Middleware\CheckApiAccess;
use App\Http\Middleware\ConfineMarketHost;
use App\Http\Middleware\EnsureAbsoluteSessionLifetime;
use App\Http\Middleware\EnsureLoopbackUsbFlash;
use App\Http\Middleware\EnsureBackofficeDesktop;
use App\Http\Middleware\EnsureWorkerPhone;
use App\Http\Middleware\EnsureCheckmateRouteAllowed;
use App\Http\Middleware\EnsureTimeRosterEnabled;
use App\Http\Middleware\EnsureRequestIdempotency;
use App\Http\Middleware\EnsureSuperuser;
use App\Http\Middleware\RecordPromoFollowVisit;
use App\Http\Middleware\EnsureTenantHasAppAccess;
use App\Http\Middleware\EnsureUserEmailIsVerified;
use App\Http\Middleware\RequireSupportTenantForSuperuser;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\ShareUiTheme;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(ConfineMarketHost::class);

        $middleware->validateCsrfTokens(except: [
            'stripe/webhook',
            'platform/usb-flash/detect',
            'platform/usb-flash/run',
            'platform/usb-flash/progress',
        ]);

        $middleware->alias([
            'superuser' => EnsureSuperuser::class,
            'backoffice.desktop' => EnsureBackofficeDesktop::class,
            'worker.phone' => EnsureWorkerPhone::class,
            'promo.follow' => RecordPromoFollowVisit::class,
            'support.tenant' => RequireSupportTenantForSuperuser::class,
            'checkmate.allowed' => EnsureCheckmateRouteAllowed::class,
            'time.roster' => EnsureTimeRosterEnabled::class,
            'api.access' => CheckApiAccess::class,
            'iot.gateway' => AuthenticateIotGateway::class,
            'sense.point' => AuthenticateSensePoint::class,
            'camera.device' => AuthenticateCamera::class,
            'clock.display' => AuthenticateClockDisplay::class,
            'usb.flash' => EnsureLoopbackUsbFlash::class,
            'idempotency' => EnsureRequestIdempotency::class,
        ]);

        // Locale-keuze (sessie) toepassen op elke web-request.
        $middleware->web(append: [
            SetLocale::class,
            ShareUiTheme::class,
            ApplySupportTenantContext::class,
            EnsureUserEmailIsVerified::class,
            EnsureTenantHasAppAccess::class,
            EnsureAbsoluteSessionLifetime::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Elke gelogde fout krijgt een referentie (WP-XXXXXX) + tenant/URL-context.
        $exceptions->context(fn (\Throwable $e) => ErrorReference::logContext($e));

        // Productie: mail naar WinProx (info@) zodra een fout gelogd wordt.
        $exceptions->report(function (\Throwable $e) {
            if (! app()->isProduction()) {
                return;
            }

            $context = ErrorReference::logContext($e);
            $send = fn () => app(SendErrorAlertAction::class)->handle($e, $context);

            app()->runningInConsole() ? $send() : app()->terminating($send);
        });

        // Foutpagina's renderen vóór web-middleware (bv. onbekende route → 404).
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                ResolveAppLocale::apply($request);
            }

            return null;
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], 422);
            }
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => $e->getMessage() ?: 'Forbidden.'], 403);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Not found.'], 404);
            }
        });

        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

            $payload = ['message' => $status === 500 ? 'Server error.' : $e->getMessage()];
            $reference = ErrorReference::for($e);

            if ($reference !== null) {
                $payload['reference'] = $reference;
            }

            return response()->json($payload, $status);
        });
    })
    // Listeners staan expliciet in AppServiceProvider::boot. Automatische discovery uit,
    // anders liep elke listener twee keer (dubbele auditlog-regels en webhooks).
    ->withEvents(discover: false)
    ->create();
