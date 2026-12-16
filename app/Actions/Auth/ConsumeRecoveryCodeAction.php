<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Spends one two-factor recovery code, exactly once.
 *
 * Check and replace share a row lock: without it two parallel requests both
 * read the code as unused and both sign in with it.
 */
final class ConsumeRecoveryCodeAction
{
    public function execute(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            if (! $locked instanceof User || ! array_any($locked->recoveryCodes(), hash_equals(?, $code))) {
                return false;
            }

            $locked->replaceRecoveryCode($code);

            return true;
        }, attempts: 3);
    }
}
