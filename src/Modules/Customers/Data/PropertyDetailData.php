<?php

declare(strict_types=1);

namespace Modules\Customers\Data;

use Modules\Customers\Models\Property;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `property` prop of the show and edit screens, and the API detail body. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PropertyDetailData extends Data
{
    /** @param list<PropertyCustomerData> $customers */
    public function __construct(
        public PropertyData $data,
        public array $customers,
    ) {}

    /** Needs `customers` loaded: see `PropertyBuilder::withCustomers()`. */
    public static function fromModel(Property $property): self
    {
        return new self(
            PropertyData::fromModel($property),
            array_values($property->customers->map(PropertyCustomerData::fromModel(...))->all()),
        );
    }
}
