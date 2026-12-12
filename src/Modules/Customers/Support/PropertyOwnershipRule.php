<?php

declare(strict_types=1);

namespace Modules\Customers\Support;

use Illuminate\Validation\ValidationException;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;

/**
 * "A property always has at least one active owner." This is the only
 * definition of the rule; every action that can break it asks here.
 *
 * Active means the customer is not deleted. The check is only sound while the
 * caller holds the locks that keep two requests from each leaving the other
 * owner in place: customers first, then properties, always in key order.
 */
final class PropertyOwnershipRule
{
    public static function hasActiveOwner(int $propertyId): bool
    {
        return CustomerProperty::query()
            ->where('property_id', $propertyId)
            ->where('role', PropertyRole::Owner->value)
            ->whereHas('customer')
            ->exists();
    }

    /** @throws ValidationException */
    public static function assertHasActiveOwner(int $propertyId, string $field, string $message): void
    {
        if (! self::hasActiveOwner($propertyId)) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /**
     * Lock the active properties these customers own, in key order. Taken after
     * the customers' own locks, so every writer agrees on one order.
     *
     * @param list<int> $customerIds
     */
    public static function lockPropertiesOwnedBy(array $customerIds): void
    {
        Property::query()
            ->whereIn('id', CustomerProperty::query()
                ->select('property_id')
                ->where('role', PropertyRole::Owner->value)
                ->whereIn('customer_id', $customerIds))
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');
    }

    /**
     * How many active properties would have no active owner left if these
     * customers were deleted. Call after `lockPropertiesOwnedBy()`.
     *
     * @param list<int> $customerIds
     */
    public static function countLeftOwnerless(array $customerIds): int
    {
        return Property::query()
            ->whereHas('links', static fn ($link) => $link
                ->where('role', PropertyRole::Owner->value)
                ->whereIn('customer_id', $customerIds))
            ->whereDoesntHave('links', static fn ($link) => $link
                ->where('role', PropertyRole::Owner->value)
                ->whereNotIn('customer_id', $customerIds)
                ->whereHas('customer'))
            ->count();
    }
}
