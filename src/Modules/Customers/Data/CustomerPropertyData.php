<?php

declare(strict_types=1);

namespace Modules\Customers\Data;

use Modules\Customers\Models\Property;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A property as seen from a customer's file: enough to show and link to it,
 * with the role the customer holds there.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class CustomerPropertyData extends Data
{
    public function __construct(
        public string $propertyUuid,
        public string $address,
        public ?string $address2,
        public ?string $city,
        public ?string $state,
        public ?string $postalCode,
        public string $role,
        public string $roleLabel,
    ) {}

    /** Needs `pivot` loaded: see `CustomerBuilder::withProperties()`. */
    public static function fromModel(Property $property): self
    {
        $role = $property->pivot->role;

        return new self(
            propertyUuid: $property->uuid,
            address: $property->address,
            address2: $property->address_2,
            city: $property->city,
            state: $property->state,
            postalCode: $property->postal_code,
            role: $role->value,
            roleLabel: $role->label(),
        );
    }
}
