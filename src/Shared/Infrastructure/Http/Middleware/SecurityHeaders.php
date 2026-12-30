<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Laravel\Horizon\Horizon;
use Laravel\Telescope\Telescope;
use Shared\Infrastructure\Http\Csp\DirectUploadStoragePreset;
use Shared\Infrastructure\Http\Csp\GoogleMapsPreset;
use Shared\Infrastructure\Http\Csp\R2PublicStoragePreset;
use Symfony\Component\HttpFoundation\Response;

/**
 * Emits the OWASP-baseline security response headers plus a per-request,
 * nonce-based Content-Security-Policy.
 *
 * The nonce is resolved from the request-scoped `csp-nonce` container binding
 * (owned by spatie/laravel-csp, NOT re-bound here) and handed to Vite
 * BEFORE the view renders, so every `@vite` / `@viteReactRefresh` tag produced
 * by the Blade root view carries a matching `nonce` attribute. This keeps
 * `script-src` free of `'unsafe-inline'`.
 *
 * Registered ahead of the Inertia middleware in bootstrap/app.php so the
 * headers survive Inertia (SSR) responses.
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $isApi = $request->is('api/*');

        if (! $isApi) {
            /** @var string $nonce */
            $nonce = app('csp-nonce');

            // Bind the nonce to Vite before the response is generated so emitted
            // asset tags inherit it.
            Vite::useCspNonce($nonce);
        }

        $response = $next($request);

        foreach ($this->staticHeaders($request) as $header => $value) {
            $response->headers->set($header, $value);
        }

        if (! $isApi) {
            $response->headers->set(
                'Content-Security-Policy',
                match (true) {
                    $this->isApiDocsRequest($request) => $this->apiDocsContentSecurityPolicy(),
                    $this->isMonitoringRequest($request) => $this->monitoringContentSecurityPolicy(),
                    default => $this->contentSecurityPolicy($nonce, $request),
                },
            );
        }

        return $response;
    }

    /**
     * Transport-agnostic hardening headers.
     *
     * @return array<string, string>
     */
    private function staticHeaders(Request $request): array
    {
        $headers = [
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-Permitted-Cross-Domain-Policies' => 'none',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Permissions-Policy' => (string) config('security.headers.permissions_policy'),
        ];

        // HSTS only over HTTPS to avoid pinning plain-HTTP local development.
        if ((bool) config('security.headers.hsts.enabled') && $request->isSecure()) {
            $value = 'max-age='.(int) config('security.headers.hsts.max_age');

            if ((bool) config('security.headers.hsts.include_subdomains')) {
                $value .= '; includeSubDomains';
            }

            if ((bool) config('security.headers.hsts.preload')) {
                $value .= '; preload';
            }

            $headers['Strict-Transport-Security'] = $value;
        }

        return $headers;
    }

    /**
     * The Scramble API docs UI (Stoplight Elements) boots from the unpkg CDN and
     * initializes via inline `<script>`/`<style>` tags inside a vendor Blade view
     * that cannot carry our per-request nonce. Under the strict app CSP all of it
     * is blocked and the page renders blank. This matches ONLY that internal,
     * access-restricted tooling page (guarded by Scramble's `RestrictedDocsAccess`
     * middleware) so it can receive a scoped CSP; every other route stays
     * nonce-strict. Default Scramble paths: `docs/api` (UI) + `docs/api.json`
     * (spec). Update these if `Scramble::configure()->expose()` changes them.
     */
    private function isApiDocsRequest(Request $request): bool
    {
        return $request->is('docs/api', 'docs/api.json', 'docs/api/*');
    }

    /**
     * Horizon and Telescope render their dashboards from vendor Blade views
     * ({@see Horizon::css()}/{@see Horizon::js()},
     * {@see Telescope::css()}/{@see Telescope::js()})
     * that inline the compiled CSS/JS directly into unscoped `<style>`/`<script>`
     * tags with no CSP nonce. Under the nonce-strict app policy every one of
     * those tags is silently dropped, leaving an unstyled, non-interactive
     * page. Access to both dashboards is already restricted by their own
     * `viewHorizon`/`viewTelescope` gates, so relaxing the CSP only for these
     * paths does not weaken the app's public attack surface.
     */
    private function isMonitoringRequest(Request $request): bool
    {
        $horizonPath = trim((string) config('horizon.path', 'horizon'), '/');
        $telescopePath = trim((string) config('telescope.path', 'telescope'), '/');

        return $request->is($horizonPath, "{$horizonPath}/*", $telescopePath, "{$telescopePath}/*");
    }

    /**
     * Scoped CSP for the Scramble docs UI only (see {@see self::isApiDocsRequest()}).
     * Permits exactly what Stoplight Elements needs — its unpkg bundle, the inline
     * boot script/style, `eval`-based syntax highlighting, and CDN webfonts — while
     * keeping `object-src`/`frame-ancestors`/`base-uri` locked down. Same-origin
     * `connect-src` is enough because the OpenAPI document is inlined into the page
     * and "Try It" calls hit this app's own API under the current session.
     */
    private function apiDocsContentSecurityPolicy(): string
    {
        $directives = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'none'"],
            'form-action' => ["'self'"],
            'img-src' => ["'self'", 'data:', 'https:'],
            'font-src' => ["'self'", 'data:', 'https://fonts.gstatic.com'],
            'style-src' => ["'self'", "'unsafe-inline'", 'https://unpkg.com', 'https://fonts.googleapis.com'],
            'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'", 'https://unpkg.com'],
            // Stoplight's "Try It" JSON editor spawns web workers from blob URLs.
            'worker-src' => ["'self'", 'blob:'],
            'connect-src' => ["'self'"],
        ];

        return collect($directives)
            ->map(static fn (array $sources, string $name): string => $name.' '.implode(' ', $sources))
            ->implode('; ');
    }

    /**
     * Scoped CSP for the Horizon/Telescope dashboards only (see
     * {@see self::isMonitoringRequest()}). Both dashboards inline their CSS/JS
     * without a nonce, so `'unsafe-inline'` is required here; their bundled
     * runtime also compiles templates via `new Function()`, so `'unsafe-eval'`
     * is required on `script-src`. `fonts.bunny.net` serves the Figtree
     * webfont both dashboards load.
     */
    private function monitoringContentSecurityPolicy(): string
    {
        $directives = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'none'"],
            'form-action' => ["'self'"],
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'", 'data:', 'https://fonts.bunny.net'],
            'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.bunny.net'],
            'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'"],
            'connect-src' => ["'self'"],
        ];

        return collect($directives)
            ->map(static fn (array $sources, string $name): string => $name.' '.implode(' ', $sources))
            ->implode('; ');
    }

    /**
     * Build the nonce-based CSP. Production stays strict on scripts and style
     * elements; only style ATTRIBUTES are relaxed (`style-src-attr`) because
     * Base UI portals position themselves with `style=""`. The one inline
     * `<style>` element is Laravel's `@fonts` block: Vite stamps it with the
     * request nonce, so `style-src-elem` allows that nonce and still needs no
     * `'unsafe-inline'`. Vite's dev client copies the nonce from the
     * `meta[property="csp-nonce"]` tag onto the style tags it injects.
     * Local development also allows the Vite dev-server origin for scripts,
     * styles, fonts and HMR; HTTPS responses add `upgrade-insecure-requests`
     * as a mixed-content safety net. Google Maps and R2 origins are merged
     * from their presets in {@see self::externalCspSources()}.
     */
    private function contentSecurityPolicy(string $nonce, Request $request): string
    {
        $isLocal = app()->environment('local');

        $external = $this->externalCspSources();

        $scriptSrc = [
            "'self'",
            "'nonce-{$nonce}'",
            // Google Maps recommends a strict nonce policy; its loader copies
            // this page's script nonce and the API stamps the same nonce on
            // the scripts/styles it injects. The host below is only a fallback
            // for browsers without CSP3 support. With 'strict-dynamic' every
            // executable script must carry the nonce in CSP3 browsers.
            "'strict-dynamic'",
            ...(array) config('security.headers.csp.script_src', []),
            ...$external['script-src'],
        ];
        $connectSrc = [
            "'self'",
            ...(array) config('security.headers.csp.connect_src', []),
            ...$external['connect-src'],
        ];
        $imgSrc = [
            "'self'",
            ...(array) config('security.headers.csp.img_src', []),
            ...$external['img-src'],
        ];
        $fontSrc = ["'self'", ...(array) config('security.headers.csp.font_src', [])];

        // External stylesheets (`@vite` → /build/assets/*.css) plus the
        // nonce-stamped inline `<style>` emitted by `@fonts` (and by Vite's
        // dev client). Base UI portals position themselves with `style=""`
        // ATTRIBUTES, which the `style-src-attr` directive covers. The PDF and
        // email templates are rendered server-side by DomPDF/mail and never
        // travel under this policy.
        $styleSrcElem = ["'self'", "'nonce-{$nonce}'"];
        $styleSrcAttr = ["'unsafe-inline'"];

        if ($isLocal) {
            // Vite dev serves the HMR client, lazily imported modules, CSS and
            // the self-hosted Bunny fonts from its own origin. Without these
            // entries `npm run dev` renders an unstyled, font-less page even
            // though the built assets work.
            // Vite is pinned to 127.0.0.1 in vite.config.js. An IPv6 literal
            // (`http://[::1]:5173`) is not a valid CSP host-source — the
            // browser ignores it and logs a policy error — so the server must
            // not write that origin into public/hot.
            $viteOrigins = ['http://localhost:5173', 'http://127.0.0.1:5173'];

            $scriptSrc = [...$scriptSrc, "'unsafe-eval'", ...$viteOrigins];
            $connectSrc = [...$connectSrc, 'ws:', 'wss:', ...$viteOrigins];
            $imgSrc = [...$imgSrc, ...$viteOrigins];
            $fontSrc = [...$fontSrc, ...$viteOrigins];
            $styleSrcElem = [...$styleSrcElem, ...$viteOrigins];
        }

        $directives = [
            'default-src' => ["'self'"],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'none'"],
            'form-action' => ["'self'"],
            'img-src' => $imgSrc,
            // Signed GET media (scene clips, voiceovers, the final video) lives
            // on the same R2 origins as the images, but `media-src` does not
            // inherit `img-src`; without this the preview elements are blocked.
            'media-src' => $imgSrc,
            'font-src' => $fontSrc,
            'script-src' => $scriptSrc,
            'style-src' => $styleSrcElem,
            'style-src-elem' => $styleSrcElem,
            'style-src-attr' => $styleSrcAttr,
            'connect-src' => $connectSrc,
        ];

        $policy = collect($directives)
            ->map(static fn (array $sources, string $name): string => $name.' '.implode(' ', $sources))
            ->implode('; ');

        // HTTPS-only defence in depth: any hard-coded `http://` subresource is
        // rewritten before the mixed-content blocker sees it. Skipped on plain
        // HTTP so local `php artisan serve` keeps working.
        if ($request->isSecure()) {
            $policy .= '; upgrade-insecure-requests';
        }

        return $policy;
    }

    /**
     * External origins owned by the CSP presets. The same classes can be used
     * by Spatie's Policy if the emitter ever changes, so this middleware and
     * the presets cannot drift apart.
     *
     * @return array{script-src: list<string>, connect-src: list<string>, img-src: list<string>}
     */
    private function externalCspSources(): array
    {
        $uploadOrigin = DirectUploadStoragePreset::uploadOrigin();
        $publicOrigin = R2PublicStoragePreset::publicOrigin();

        $connectSrc = GoogleMapsPreset::connectSources();

        if ($uploadOrigin !== null) {
            $connectSrc[] = $uploadOrigin;
        }

        $imgSrc = [];

        if ($publicOrigin !== null) {
            $imgSrc[] = $publicOrigin;
        }

        // Signed GET URLs (`temporaryUrl()`) point at the S3 endpoint, not at
        // the public bucket URL, and are rendered as <img> signatures.
        if ($uploadOrigin !== null) {
            $imgSrc[] = $uploadOrigin;
        }

        return [
            'script-src' => GoogleMapsPreset::scriptSources(),
            'connect-src' => $connectSrc,
            'img-src' => array_values(array_unique($imgSrc)),
        ];
    }
}
