<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Auth\RecordFailedLoginAction;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Reads the durable account-lockout state written by
 * {@see RecordFailedLoginAction}.
 *
 * The check is deliberately time-based and not "attempts >= max": a lock is a
 * deadline, so a request at minute 61 succeeds without any scheduled job
 * having to unlock the row first.
 */
final class AccountLockout
{
    public static function active(User $user): bool
    {
        return $user->locked_until instanceof Carbon && $user->locked_until->isFuture();
    }
}
