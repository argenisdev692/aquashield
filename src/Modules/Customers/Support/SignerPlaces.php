<?php

declare(strict_types=1);

namespace Modules\Customers\Support;

use Illuminate\Validation\ValidationException;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\CustomerProperty;

/**
 * "One person per role": a property has at most one owner, one co-owner and one
 * additional signer, so three people in all. This is the only definition of it.
 *
 * Active means the customer is not deleted. A deleted customer holds no place:
 * its link goes when somebody takes it.
 */
final class SignerPlaces
{
    public static function message(): string
    {
        return 'A property has at most one owner, one co-owner and one additional signer.';
    }

    /**
     * Frees `$role` for this customer, or refuses. A taken co-owner or additional
     * signer place is refused. The owner place is handed over instead, because a
     * property is never without an owner: the previous one moves to the place the
     * new owner leaves, or else to the first free one.
     *
     * Only sound while the caller holds the property's lock.
     *
     * @param PropertyRole|null $leaving the place this customer holds now
     *
     * @throws ValidationException
     */
    public static function take(int $propertyId, int $customerId, PropertyRole $role, ?PropertyRole $leaving): void
    {
        $others = CustomerProperty::query()
            ->with('customer:id,deleted_at')
            ->where('property_id', $propertyId)
            ->where('customer_id', '!=', $customerId)
            ->get();
        // `customer` is null when the customer is deleted: the soft-delete scope applies.
        [$active, $stale] = $others->partition(static fn (CustomerProperty $link): bool => $link->getRelationValue('customer') !== null);
        $stale->where('role', $role)->each(static fn (CustomerProperty $link) => $link->delete());

        $holder = $active->firstWhere('role', $role);

        if ($holder === null) {
            return;
        }

        if ($role !== PropertyRole::Owner) {
            throw ValidationException::withMessages([
                'role' => 'This property already has '.($role === PropertyRole::CoOwner ? 'a co-owner' : 'an additional signer').'.',
            ]);
        }

        $next = $leaving ?? collect([PropertyRole::CoOwner, PropertyRole::AdditionalSigner])
            ->first(static fn (PropertyRole $free): bool => ! $active->contains('role', $free));

        if ($next === null) {
            throw ValidationException::withMessages([
                'role' => 'This property already has three people. Remove one first.',
            ]);
        }

        $stale->where('role', $next)->each(static fn (CustomerProperty $link) => $link->delete());
        $holder->role = $next;
        $holder->save();
    }
}
