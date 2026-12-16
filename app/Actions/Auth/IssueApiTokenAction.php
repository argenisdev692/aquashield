<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use App\Support\ApiTokenPolicy;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\NewAccessToken;

/** Issues the token of a fresh password sign-in: one per device name. */
final class IssueApiTokenAction
{
    public function execute(User $user, string $device): NewAccessToken
    {
        return DB::transaction(function () use ($user, $device): NewAccessToken {
            // Serialises parallel sign-ins of one account, so the delete below
            // cannot miss a token that is being created.
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            $user->tokens()->where('name', $device)->delete();

            return $user->createToken($device, ['*'], ApiTokenPolicy::expiresAt($user, now()));
        }, attempts: 3);
    }
}
