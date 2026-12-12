<?php

declare(strict_types=1);

namespace Modules\Customers\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Modules\Customers\Support\PropertyOwnershipRule;

/**
 * Take a customer off a property. Removing the last active owner is refused;
 * the rule is checked once the row is gone, inside the transaction, so a
 * refusal rolls the removal back.
 */
final readonly class UnlinkCustomerFromPropertyAction
{
    public function execute(string $propertyUuid, string $customerUuid): void
    {
        DB::transaction(static function () use ($propertyUuid, $customerUuid): void {
            $property = Property::query()->where('uuid', $propertyUuid)->lockForUpdate()->firstOrFail(['id']);

            $link = CustomerProperty::query()
                ->where('property_id', $property->id)
                ->whereHas('customer', static fn ($customer) => $customer->where('uuid', $customerUuid))
                ->firstOrFail();

            $link->delete();

            PropertyOwnershipRule::assertHasActiveOwner(
                $property->id,
                'customer_uuid',
                'A property must keep at least one owner. Make another customer an owner first.',
            );
        }, attempts: 3);
    }
}
