<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

/**
 * One answer for every reset-link request.
 *
 * It replaces both of Fortify's responses: an unknown address, a throttled one
 * and a real send must be indistinguishable, or the form tells anyone which
 * addresses have an account (OWASP Forgot Password).
 */
final class NeutralPasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse, SuccessfulPasswordResetLinkRequestResponse
{
    private const string MESSAGE = 'If that email is registered, a password reset link is on its way.';

    public function toResponse($request): JsonResponse|RedirectResponse
    {
        return $request->wantsJson()
            ? response()->json(['message' => __(self::MESSAGE)])
            : back()->with('status', __(self::MESSAGE));
    }
}
