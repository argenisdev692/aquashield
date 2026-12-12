<?php

declare(strict_types=1);

namespace Modules\Customers\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;

/**
 * The only create and update path of a property, web and API.
 *
 * A property is born with its people: creating one without an owner is
 * refused here, not only in the form, because the rule must hold for every
 * caller. Updating changes the address fields; who is linked changes through
 * `LinkCustomerToPropertyAction` and `UnlinkCustomerFromPropertyAction`.
 */
final readonly class SavePropertyAction
{
    /**
     * @param array<string, mixed> $attributes validated address fields
     * @param string|null $uuid the property to update, null to create one
     * @param list<array{customer_uuid: string, role: string}> $customers required when creating
     * @param int|null $actorId the signed-in user, recorded on create only
     */
    public function execute(array $attributes, ?string $uuid = null, array $customers = [], ?int $actorId = null): Property
    {
        try {
            return DB::transaction(static function () use ($attributes, $uuid, $customers, $actorId): Property {
                if ($uuid !== null) {
                    $property = Property::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();
                    $property->fill($attributes)->save();

                    return $property;
                }

                return self::create($attributes, $customers, $actorId);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['address' => 'A property with this address already exists.']);
        }
    }

    /**
     * @param array<string, mixed> $attributes
     * @param list<array{customer_uuid: string, role: string}> $customers
     */
    private static function create(array $attributes, array $customers, ?int $actorId): Property
    {
        $roles = [];

        foreach ($customers as $entry) {
            // Stored uuids are lower-case, and an upper-case one must still find its row.
            $roles[strtolower($entry['customer_uuid'])] = PropertyRole::from($entry['role']);
        }

        if (! in_array(PropertyRole::Owner, $roles, true)) {
            throw ValidationException::withMessages(['customers' => 'A property needs at least one owner.']);
        }

        // Shared locks in key order: a customer cannot be deleted while it is being linked.
        $found = Customer::query()
            ->whereIn('uuid', array_keys($roles))
            ->orderBy('id')
            ->sharedLock()
            ->get(['id', 'uuid']);

        if ($found->count() !== count($roles)) {
            throw ValidationException::withMessages(['customers' => 'One of these customers is not available.']);
        }

        $property = new Property;
        $property->created_by_id = $actorId;
        $property->fill($attributes)->save();

        foreach ($found as $customer) {
            CustomerProperty::link($customer->id, $property->id, $roles[$customer->uuid]);
        }

        return $property;
    }
}
