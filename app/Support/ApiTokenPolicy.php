<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Shared\Domain\Enums\Role;

/**
 * How long a Sanctum token lives.
 *
 * Two bounds: a short one per token, renewed by refreshing, and an absolute one
 * from the password sign-in, so a stolen token cannot be refreshed for ever.
 */
final class ApiTokenPolicy
{
    public static function sessionDeadline(CarbonInterface $signedInAt): Carbon
    {
        $days = clamp((int) config('auth.hardening.api.max_session_days', 7), 1, 90);

        return Carbon::instance($signedInAt)->addDays($days);
    }

    public static function expiresAt(User $user, CarbonInterface $signedInAt): Carbon
    {
        // 1 hour for admin surfaces, 24 hours otherwise.
        $hours = $user->hasAnyRole([Role::SuperAdmin->value, Role::Admin->value]) ? 1 : 24;

        return now()->addHours($hours)->min(self::sessionDeadline($signedInAt));
    }
}
