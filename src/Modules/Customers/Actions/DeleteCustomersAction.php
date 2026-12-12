<?php

declare(strict_types=1);

namespace Modules\Customers\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Models\Customer;
use Modules\Customers\Support\PropertyOwnershipRule;

/**
 * The only delete path of customers, web and API. A customer who is the last
 * active owner of a property cannot be deleted; one such customer refuses the
 * whole request, so a bulk delete never half-applies.
 *
 * Lock order is customers, then the properties they own, both by key. Linking
 * a customer takes the same order, so the two cannot deadlock or slip past.
 */
final readonly class DeleteCustomersAction
{
    /**
     * @param array<int, string> $uuids
     * @return int customers deleted; unknown and already deleted ids are skipped
     */
    public function execute(array $uuids): int
    {
        return DB::transaction(static function () use ($uuids): int {
            /** @var list<int> $ids */
            $ids = Customer::query()
                ->whereIn('uuid', $uuids)
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            PropertyOwnershipRule::lockPropertiesOwnedBy($ids);
            $blocked = PropertyOwnershipRule::countLeftOwnerless($ids);

            if ($blocked > 0) {
                throw ValidationException::withMessages([
                    'uuids' => $blocked === 1
                        ? 'One property would be left without an owner. Add another owner to it first.'
                        : $blocked.' properties would be left without an owner. Add another owner to each first.',
                ]);
            }

            return Customer::query()->deleteEach($uuids);
        }, attempts: 3);
    }
}
