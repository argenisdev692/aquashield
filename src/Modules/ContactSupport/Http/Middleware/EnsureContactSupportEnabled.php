<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Operational kill switch. It runs before validation, so a disabled intake
 * answers 404 to any request, valid or not.
 */
final class EnsureContactSupportEnabled
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('contact-support.enabled'), 404);

        return $next($request);
    }
}
