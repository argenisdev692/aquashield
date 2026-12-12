<?php

declare(strict_types=1);

namespace Modules\Customers\Data;

use Modules\Customers\Models\Customer;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class CustomerData extends Data
{
    public function __construct(
        public string $uuid,
        public string $firstName,
        public ?string $lastName,
        public string $fullName,
        public string $email,
        public ?string $cellPhone,
        public ?string $homePhone,
        public ?string $occupation,
        public ?int $propertiesCount,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    /** `propertiesCount` is filled by `CustomerBuilder::withPropertiesCount()`; null otherwise. */
    public static function fromModel(Customer $customer): self
    {
        return new self(
            uuid: $customer->uuid,
            firstName: $customer->first_name,
            lastName: $customer->last_name,
            fullName: $customer->fullName(),
            email: $customer->email,
            cellPhone: $customer->cell_phone,
            homePhone: $customer->home_phone,
            occupation: $customer->occupation,
            propertiesCount: array_key_exists('properties_count', $customer->getAttributes()) ? (int) $customer->getAttributes()['properties_count'] : null,
            createdAt: $customer->created_at?->toIso8601String(),
            updatedAt: $customer->updated_at?->toIso8601String(),
            deletedAt: $customer->deleted_at?->toIso8601String(),
        );
    }
}
