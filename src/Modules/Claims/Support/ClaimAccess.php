<?php

declare(strict_types=1);

namespace Modules\Claims\Support;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Claims\Models\Claim;
use Shared\Domain\Enums\Permission;

/**
 * Which claims a person reaches. The route permission says what they may do;
 * this says to which rows: their own, unless they hold `MANAGE_ALL_CLAIM`.
 * Lists and bulk actions apply the same rule through `ClaimBuilder::visibleTo`.
 */
final class ClaimAccess
{
    public static function managesAll(User $actor): bool
    {
        return $actor->can(Permission::ManageAllClaim->value);
    }

    /**
     * Whether a claim may put an existing customer on a property they are not on.
     * Without this, filing a claim would hand out any customer's contact data.
     */
    public static function managesProperties(User $actor): bool
    {
        return $actor->can(Permission::UpdateProperty->value);
    }

    /** @throws AuthorizationException */
    public static function assertReaches(User $actor, Claim $claim): void
    {
        if (! self::managesAll($actor) && $claim->user_id_ref_by !== $actor->id) {
            throw new AuthorizationException('This claim belongs to someone else.');
        }
    }

    /** 404 for an unknown claim, 403 for one that is not the actor's. */
    public static function find(User $actor, string $uuid, bool $withTrashed = false): Claim
    {
        $query = Claim::query()->where('uuid', $uuid);

        if ($withTrashed) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        $claim = $query->firstOrFail();
        self::assertReaches($actor, $claim);

        return $claim;
    }
}
