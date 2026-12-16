<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\ApiTokenPolicy;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Swaps a token for a new one of the same session.
 *
 * `created_at` is carried over, so on a token it means "signed in at" and the
 * absolute limit survives any number of refreshes.
 */
final class RotateApiTokenAction
{
    /**
     * @throws AuthenticationException when the session is over or already rotated
     */
    public function execute(User $user, PersonalAccessToken $current): NewAccessToken
    {
        $signedInAt = $current->created_at ?? now();

        if (ApiTokenPolicy::sessionDeadline($signedInAt)->isPast()) {
            $current->delete();

            throw new AuthenticationException('Your session has ended. Sign in again.');
        }

        return DB::transaction(function () use ($user, $current, $signedInAt): NewAccessToken {
            // The delete is the claim: of two parallel refreshes only one
            // removes the row, and only that one gets a successor.
            if ($user->tokens()->whereKey($current->getKey())->delete() === 0) {
                throw new AuthenticationException;
            }

            $next = $user->createToken(
                (string) $current->name,
                $current->abilities ?? ['*'],
                ApiTokenPolicy::expiresAt($user, $signedInAt),
            );

            $next->accessToken->forceFill(['created_at' => $signedInAt])->save();

            return $next;
        }, attempts: 3);
    }
}
