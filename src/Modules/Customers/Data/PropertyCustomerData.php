<?php

declare(strict_types=1);

namespace Modules\Customers\Data;

use Modules\Customers\Models\Customer;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A customer as seen from a property's file. Name and role only: the e-mail and
 * phones stay behind the customer's own `VIEW_CUSTOMER` permission.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class PropertyCustomerData extends Data
{
    public function __construct(
        public string $customerUuid,
        public string $fullName,
        public string $role,
        public string $roleLabel,
    ) {}

    /** Needs `pivot` loaded: see `PropertyBuilder::withCustomers()`. */
    public static function fromModel(Customer $customer): self
    {
        $role = $customer->pivot->role;

        return new self(
            customerUuid: $customer->uuid,
            fullName: $customer->fullName(),
            role: $role->value,
            roleLabel: $role->label(),
        );
    }
}
