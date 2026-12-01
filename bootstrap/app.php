<?php

declare(strict_types=1);

use App\Http\Middleware\EnforceIdleSession;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ThrottleAuthRoutes;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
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

/*
 * Trusted proxy CIDRs. The platform edge terminates TLS and sets
 * X-Forwarded-Proto; production should set TRUSTED_PROXIES to the Railway
 * edge ranges (comma-separated). A wildcard is the local/back-compat default:
 * it also means a client-supplied X-Forwarded-For must be overwritten by the
 * edge, or IP-keyed throttles can be spoofed.
 */
$trustedProxies = env('TRUSTED_PROXIES', '*');
$trustedProxies = is_string($trustedProxies) && $trustedProxies !== '' && $trustedProxies !== '*'
    ? array_values(array_filter(array_map('trim', explode(',', $trustedProxies))))
    : '*';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) use ($trustedProxies): void {
        // Railway terminates TLS at its edge proxy and forwards the original
        // scheme in X-Forwarded-Proto. Without trusting that proxy Laravel
        // believes every request is plain HTTP, so @vite/asset() emit
        // `http://...` URLs on an HTTPS page: mixed content blocks the JS and
        // CSP `'self'` no longer matches the assets (black screen). The
        // container is only reachable through the platform edge, so trusting
        // the forwarded headers is safe and survives Railway's dynamic IPs.
        $middleware->trustProxies(at: $trustedProxies);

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
    })->create();
