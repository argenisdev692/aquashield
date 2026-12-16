<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;

/**
 * A refused reset always blames the link.
 *
 * Fortify's default says "we can't find a user with that email address" for an
 * unknown address and "this token is invalid" for a known one.
 */
final class NeutralPasswordResetFailureResponse implements FailedPasswordResetResponse
{
    /**
     * @throws ValidationException
     */
    public function toResponse($request): never
    {
        throw ValidationException::withMessages(['email' => __('passwords.token')]);
    }
}
