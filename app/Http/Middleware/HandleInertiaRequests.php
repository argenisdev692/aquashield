<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Data\Auth\IdleSessionData;
use App\Data\Auth\UserData;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Shared\Application\Queries\PendingCookieConsent;
use Shared\Domain\Ports\StoragePort;

class HandleInertiaRequests extends Middleware
{
    // NOTE: CSP/Vite nonce sync lives in Shared's SecurityHeaders middleware
    // (prepended in bootstrap/app.php) — not here. One owner, no duplication.
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        // Closures: a JSON data request reaches this middleware too, and must not
        // pay for props it never renders.
        return [
            ...parent::share($request),
            /*
             * The shell filters its destinations by this list. It is a courtesy,
             * not a control: every route still re-checks its permission.
             */
            'authPermissions' => static fn (): array => $user instanceof User && ! $request->expectsJson()
                ? $user->getAllPermissions()
                    ->pluck('name')
                    ->map(static fn (mixed $name): string => (string) $name)
                    ->values()
                    ->all()
                : [],
            /*
             * Capability, not a role list: the shell hides the Users rail entry
             * unless the account can manage staff. The route group re-checks
             * the same Gate, so hiding the link is defence in depth.
             */
            'canManageStaff' => static fn (): bool => $user instanceof User && $user->can('manage-staff'),
            'canManageAccess' => static fn (): bool => $user instanceof User && $user->can('manage-access'),
            'flash' => [
                // Modules flash success under either key; the screen reads one.
                'status' => session('status') ?? session('success'),
                'error' => session('error'),
            ],
            // null whenever the visitor owes no decision, which is the common
            // case: one shared prop, typed from `CookieConsentData` via
            // `typescript:transform`, and the Vue banner renders nothing for it.
            'cookieConsent' => app(PendingCookieConsent::class)($request),

            // Null for guests. Authenticated pages mount the idle warning with
            // these two numbers; the countdown itself is client-side.
            'authIdle' => $user === null
                ? null
                : new IdleSessionData(
                    warnAfterSeconds: max(1, (int) config('auth.hardening.idle.warn_after_minutes', 5)) * 60,
                    graceSeconds: max(10, (int) config('auth.hardening.idle.grace_seconds', 60)),
                    keepAliveEndpoint: route('auth.keep-alive'),
                    logoutEndpoint: route('logout'),
                ),
            'user' => static fn (): ?array => $user instanceof User
                ? UserData::fromModel($user, app(StoragePort::class))->toArray()
                : null,

            /*
             * True only for a signed-in user with no passkey and no recorded
             * dismissal. One indexed `exists()` per rendered page; the
             * dashboard is the only consumer, and the prompt is a courtesy,
             * never a gate.
             *
             * `getRawOriginal` rather than the attribute accessor: strict mode
             * (`Model::shouldBeStrict`) throws on an attribute a freshly created
             * model never loaded, and `null` is exactly the right answer there.
             */
            'passkeyPrompt' => static fn (): ?bool => $user instanceof User
                ? $user->getRawOriginal('passkey_prompt_dismissed_at') === null
                    && $user->passkeys()->doesntExist()
                : null,
        ];
    }
}
