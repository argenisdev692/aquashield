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
use Modules\Customers\Support\PropertyOwnershipRule;

/**
 * The only restore path of properties, web and API. A property returns only
 * with an active owner (its owners may have been deleted while it was), and
 * only if no other active property took its address since.
 */
final readonly class RestorePropertiesAction
{
    /**
     * @param array<int, string> $uuids
     * @return int properties restored; unknown and active ids are skipped
     */
    public function execute(array $uuids): int
    {
        try {
            return DB::transaction(static function () use ($uuids): int {
                /** @var list<int> $propertyIds */
                $propertyIds = Property::query()->onlyTrashed()->whereIn('uuid', $uuids)->orderBy('id')->pluck('id')->all();

                // Customers first, then properties: the order every writer locks in.
                $ownerIds = CustomerProperty::query()
                    ->whereIn('property_id', $propertyIds)
                    ->where('role', PropertyRole::Owner->value)
                    ->distinct()
                    ->orderBy('customer_id')
                    ->pluck('customer_id');
                Customer::query()->whereKey($ownerIds->all())->orderBy('id')->sharedLock()->pluck('id');
                Property::query()->onlyTrashed()->whereKey($propertyIds)->orderBy('id')->lockForUpdate()->pluck('id');

                foreach ($propertyIds as $propertyId) {
                    PropertyOwnershipRule::assertHasActiveOwner(
                        $propertyId,
                        'uuids',
                        'A property cannot return without an owner. Restore its owner first. If another customer now uses the owner\'s e-mail, change that e-mail before restoring.',
                    );
                }

                return Property::query()->restoreEach($uuids);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'uuids' => 'Another property now uses the address of a property you are restoring.',
            ]);
        }
    }
}
