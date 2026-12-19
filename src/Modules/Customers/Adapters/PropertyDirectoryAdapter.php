<?php

declare(strict_types=1);

namespace Modules\Customers\Adapters;

use Illuminate\Validation\ValidationException;
use Modules\Customers\Actions\LinkCustomerToPropertyAction;
use Modules\Customers\Actions\SavePropertyAction;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Modules\Customers\Support\PropertyValidation;
use Shared\Domain\Ports\PropertyDirectory;

/** Properties as other modules see them; bound in `SharedServiceProvider`. */
final readonly class PropertyDirectoryAdapter implements PropertyDirectory
{
    public function __construct(
        private SavePropertyAction $save,
        private LinkCustomerToPropertyAction $link,
    ) {}

    public function inputRules(): array
    {
        return PropertyValidation::rules();
    }

    public function normalizeInput(array $input): array
    {
        return PropertyValidation::normalize($input);
    }

    public function options(?string $search, int $limit = 20): array
    {
        $options = [];

        $properties = Property::query()
            ->search($search)
            ->orderBy('address')
            ->orderBy('uuid')
            ->limit($limit)
            ->get(['uuid', 'address', 'address_2', 'city', 'state', 'zip_code']);

        foreach ($properties as $property) {
            $options[$property->uuid] = $property->addressLine();
        }

        return $options;
    }

    public function joinableRoles(): array
    {
        $roles = [];

        foreach ([PropertyRole::CoOwner, PropertyRole::AdditionalSigner] as $role) {
            $roles[$role->value] = $role->label();
        }

        return $roles;
    }

    public function createOwnedBy(array $attributes, string $ownerUuid, ?int $actorId, array $signers = []): int
    {
        return $this->save->execute(
            $attributes,
            customers: [['customer_uuid' => $ownerUuid, 'role' => PropertyRole::Owner->value], ...$signers],
            actorId: $actorId,
        )->id;
    }

    public function wasRegisteredBy(string $propertyUuid, int $userId): bool
    {
        return Property::query()->where('uuid', $propertyUuid)->where('created_by_id', $userId)->exists();
    }

    public function attach(string $propertyUuid, ?string $customerUuid, ?string $role, bool $mayAdd): int
    {
        $property = Property::query()->where('uuid', $propertyUuid)->lockForUpdate()->first(['id']);

        if ($property === null) {
            throw ValidationException::withMessages(['property_uuid' => 'This property is not available.']);
        }

        if ($customerUuid === null || $this->isOn($property->id, $customerUuid)) {
            return $property->id;
        }

        if (! $mayAdd) {
            throw ValidationException::withMessages([
                'customer' => 'This person is not on the property. Ask someone who manages properties to add them.',
            ]);
        }

        if ($role === null || ! array_key_exists($role, $this->joinableRoles())) {
            throw ValidationException::withMessages([
                'customer_role' => 'This customer is not on the property yet. Say whether they are a co-owner or an additional signer.',
            ]);
        }

        $this->link->execute($propertyUuid, $customerUuid, PropertyRole::from($role));

        return $property->id;
    }

    private function isOn(int $propertyId, string $customerUuid): bool
    {
        return CustomerProperty::query()
            ->where('property_id', $propertyId)
            ->whereIn('customer_id', Customer::query()->where('uuid', $customerUuid)->select('id'))
            ->exists();
    }
}
