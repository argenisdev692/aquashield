<?php

declare(strict_types=1);

namespace Modules\Customers\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Modules\Customers\Support\PropertyOwnershipRule;
use Modules\Customers\Support\SignerPlaces;

/**
 * Put a customer on a property, or change the role it already holds there. One
 * call either way, so a client never has to know which it is doing.
 *
 * `SignerPlaces` decides whether the role can be taken, handing the owner place
 * over when needed. Demoting the last owner is refused: the rule is checked once
 * the row is written, inside the transaction, so a refusal rolls it back.
 */
final readonly class LinkCustomerToPropertyAction
{
    public function execute(string $propertyUuid, string $customerUuid, PropertyRole $role): CustomerProperty
    {
        return DB::transaction(static function () use ($propertyUuid, $customerUuid, $role): CustomerProperty {
            // Customer first, then property: the order DeleteCustomersAction locks in.
            $customer = Customer::query()->where('uuid', $customerUuid)->sharedLock()->firstOrFail(['id']);
            $property = Property::query()->where('uuid', $propertyUuid)->lockForUpdate()->firstOrFail(['id']);

            $link = CustomerProperty::query()
                ->where('customer_id', $customer->id)
                ->where('property_id', $property->id)
                ->first();

            if ($link?->role === $role) {
                return $link;
            }

            SignerPlaces::take($property->id, $customer->id, $role, $link?->role);

            if ($link === null) {
                $link = CustomerProperty::link($customer->id, $property->id, $role);
            } else {
                $link->role = $role;
                $link->save();
            }

            PropertyOwnershipRule::assertHasActiveOwner(
                $property->id,
                'role',
                'A property must keep at least one owner. Make another customer the owner instead.',
            );

            return $link;
        }, attempts: 3);
    }
}
