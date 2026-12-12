<?php

declare(strict_types=1);

namespace Modules\Customers\Data;

use Modules\Customers\Models\Property;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class PropertyData extends Data
{
    public function __construct(
        public string $uuid,
        public string $address,
        public ?string $address2,
        public ?string $city,
        public ?string $state,
        public ?string $postalCode,
        public string $country,
        public ?string $latitude,
        public ?string $longitude,
        public ?int $customersCount,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    /** `customersCount` is filled by `PropertyBuilder::withCustomersCount()`; null otherwise. */
    public static function fromModel(Property $property): self
    {
        return new self(
            uuid: $property->uuid,
            address: $property->address,
            address2: $property->address_2,
            city: $property->city,
            state: $property->state,
            postalCode: $property->postal_code,
            country: $property->country,
            latitude: $property->latitude,
            longitude: $property->longitude,
            customersCount: array_key_exists('customers_count', $property->getAttributes()) ? (int) $property->getAttributes()['customers_count'] : null,
            createdAt: $property->created_at?->toIso8601String(),
            updatedAt: $property->updated_at?->toIso8601String(),
            deletedAt: $property->deleted_at?->toIso8601String(),
        );
    }
}
