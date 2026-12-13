<?php

declare(strict_types=1);

namespace Modules\Customers\Data;

use Modules\Customers\Models\Customer;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * The `customer` prop of the show screen, and the API detail body. The
 * addresses are sent only to someone who holds `VIEW_PROPERTY`.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class CustomerDetailData extends Data
{
    /** @param list<CustomerPropertyData> $properties */
    public function __construct(
        public CustomerData $data,
        public array $properties,
    ) {}

    /**
     * With `$withProperties`, needs them loaded: see `CustomerBuilder::withProperties()`.
     * Without it the relation is never read and the list is empty.
     */
    public static function fromModel(Customer $customer, bool $withProperties): self
    {
        return new self(
            CustomerData::fromModel($customer),
            $withProperties ? array_values($customer->properties->map(CustomerPropertyData::fromModel(...))->all()) : [],
        );
    }
}
