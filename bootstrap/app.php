<?php

declare(strict_types=1);

use App\Http\Middleware\EnforceIdleSession;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ThrottleAuthRoutes;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Modules\Backups\Domain\Exceptions\BackupDestinationUnavailable;
use Modules\Campaigns\Domain\Exceptions\CampaignApprovalRequiredException;
use Modules\Campaigns\Domain\Exceptions\CampaignConflictException;
use Modules\Campaigns\Domain\Exceptions\CampaignNotEditableException;
use Modules\Campaigns\Domain\Exceptions\CampaignNotFoundException;
use Modules\Campaigns\Domain\Exceptions\CampaignQuotaExceededException;
use Modules\Campaigns\Domain\Exceptions\CampaignSceneNotFoundException;
use Modules\Campaigns\Domain\Exceptions\InvalidCampaignTransitionException;
use Modules\Campaigns\Domain\Exceptions\InvalidStoryboardException;
use Modules\LeadAppointment\Domain\Exceptions\AppointmentNotFoundException;
use Modules\LeadAppointment\Domain\Exceptions\AvailabilityConflictException;
use Modules\LeadAppointment\Domain\Exceptions\CapacityExceededException;
use Modules\LeadAppointment\Domain\Exceptions\InvalidSchedulingTimezoneException;
use Modules\LeadAppointment\Domain\Exceptions\InvalidStatusTransitionException;
use Modules\LeadAppointment\Domain\Exceptions\LeadHasAppointmentsException;
use Modules\LeadAppointment\Domain\Exceptions\LeadNotFoundException;
use Modules\LeadAppointment\Domain\Exceptions\LeadRestoreConflictException;
use Modules\LeadAppointment\Domain\Exceptions\PastDateException;
use Modules\LeadAppointment\Domain\Exceptions\PastDateSchedulingException;
use Modules\LeadAppointment\Domain\Exceptions\SlotUnavailableException;
use Modules\SocialMedia\Domain\Exceptions\InvalidSocialMediaStatusTransitionException;
use Modules\SocialMedia\Domain\Exceptions\SocialMediaContentNotFoundException;
use Modules\SocialMedia\Domain\Exceptions\SocialMediaPlatformNotFoundException;
use Shared\Infrastructure\Http\Middleware\AssignRequestId;
use Shared\Infrastructure\Http\Middleware\SecurityHeaders;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

$app = Application::configure(basePath: dirname(__DIR__))
    // Listeners are wired by hand in their providers. Discovery would register
    // every `handle*` method a second time: duplicate audit rows and emails.
    ->withEvents(discover: false)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Correlation id before any other middleware so an early failure still
        // has a request id in the log context; successful responses echo it.
        $middleware->prepend(AssignRequestId::class);

        // SecurityHeaders FIRST: nonce sync (Vite) + CSP/OWASP headers must
        // exist before HandleInertiaRequests renders the root view.
        $middleware->web(prepend: [
            SecurityHeaders::class,
        ]);
        $middleware->api(prepend: [
            SecurityHeaders::class,
        ]);
        $middleware->web(append: [
            // Runs before Inertia renders: an expired session must never
            // produce a page payload for a user who is already signed out.
            EnforceIdleSession::class,
            // Account suspension is immediate: an existing session is
            // terminated before the page is built, not on the next login.
            EnsureAccountIsActive::class,
            // Fortify owns the password-confirm/change/reset routes, so their
            // rate limits are applied by route name here rather than in a route
            // file.
            ThrottleAuthRoutes::class,
            // Invalidates every other web session when the password hash
            // changes, including with Redis/array sessions where the reset
            // action cannot delete session rows directly.
            AuthenticateSession::class,
            HandleInertiaRequests::class,
        ]);
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'account.active' => EnsureAccountIsActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A failed save redirects back with the request flashed into the session.
        // A taxpayer number and a drawn signature must never be written there.
        $exceptions->dontFlash(['tin', 'signature_image']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (LeadNotFoundException|AppointmentNotFoundException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json(['message' => $exception->getMessage()], 404);
        });

        // A missing or unpublished social media package is a 404 for both
        // surfaces; the public API must not distinguish "not published" from
        // "never existed".
        $exceptions->render(function (SocialMediaContentNotFoundException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 404);
            }

            abort(404, $exception->getMessage());
        });

        $exceptions->render(function (SocialMediaPlatformNotFoundException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 404);
            }

            abort(404, $exception->getMessage());
        });

        $exceptions->render(function (InvalidSocialMediaStatusTransitionException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => ['status' => [$exception->getMessage()]],
                ], 422);
            }

            return back()->withErrors(['status' => $exception->getMessage()]);
        });

        $exceptions->render(function (SlotUnavailableException|PastDateSchedulingException|CapacityExceededException|InvalidStatusTransitionException|InvalidSchedulingTimezoneException|AvailabilityConflictException|LeadHasAppointmentsException|LeadRestoreConflictException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json(['message' => $exception->getMessage()], 422);
        });

        // A date moved to a day that is over is a validation error under its own
        // field. The web controllers catch it first and redirect back.
        $exceptions->render(function (PastDateException $exception, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'errors' => [$exception->field => [$exception->getMessage()]],
            ], 422);
        });

        // An unreachable destination is a 503, not an empty inventory: the
        // panel must not imply the backups are gone when it cannot see them.
        $exceptions->render(function (BackupDestinationUnavailable $exception, Request $request) {
            if ($request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return response()->json(['message' => $exception->getMessage()], 503);
            }

            abort(503, $exception->getMessage());
        });

        // --- Campaigns Studio -------------------------------------------------
        $exceptions->render(function (CampaignNotFoundException|CampaignSceneNotFoundException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 404);
            }

            abort(404, $exception->getMessage());
        });

        $exceptions->render(function (CampaignConflictException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => ['script_version' => [$exception->getMessage()]],
                ], 409);
            }

            return back()->withErrors(['campaign' => $exception->getMessage()]);
        });

        $exceptions->render(function (InvalidCampaignTransitionException|CampaignNotEditableException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => ['status' => [$exception->getMessage()]],
                ], 409);
            }

            return back()->withErrors(['status' => $exception->getMessage()]);
        });

        $exceptions->render(function (CampaignApprovalRequiredException|InvalidStoryboardException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'errors' => ['approval' => [$exception->getMessage()]],
                ], 422);
            }

            return back()->withErrors(['approval' => $exception->getMessage()]);
        });

        $exceptions->render(function (CampaignQuotaExceededException $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 429);
            }

            return back()->withErrors(['quota' => $exception->getMessage()]);
        });
    })
    ->create();

/*
 * Trusted proxies are resolved at boot, not at file scope: env() at the top of
 * this file runs before .env is loaded, so a TRUSTED_PROXIES value that only
 * lives in .env would silently fall back to "*". The platform edge terminates
 * TLS and forwards the original scheme in X-Forwarded-Proto; without trusting
 * it Laravel believes every request is plain HTTP, so @vite/asset() emit
 * `http://...` URLs on an HTTPS page (mixed content, CSP blocks the assets).
 *
 * "*" is the local default and is refused in production: Symfony would trust a
 * client-supplied X-Forwarded-For, so rotating that header lands each request
 * in a fresh rate-limit bucket and defeats every IP-keyed throttle.
 */
$app->booted(function () use ($app): void {
    $configured = env('TRUSTED_PROXIES', '*');

    $proxies = is_string($configured) && $configured !== '' && $configured !== '*'
        ? array_values(array_filter(array_map('trim', explode(',', $configured))))
        : '*';

    if ($app->isProduction() && ($proxies === '*' || $proxies === [])) {
        throw new RuntimeException(
            'TRUSTED_PROXIES must list the platform edge CIDRs in production; "*" lets clients '
            .'spoof X-Forwarded-For and bypass the IP-keyed login, OTP and contact throttles.',
        );
    }

    TrustProxies::at($proxies);
});

return $app;
