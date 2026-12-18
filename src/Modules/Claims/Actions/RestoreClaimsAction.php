<?php

declare(strict_types=1);

namespace Modules\Claims\Actions;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Claims\Models\Claim;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\Property;

/**
 * The only restore path of claims. A claim does not return onto a deleted
 * property or claimant, and one such claim refuses the whole request.
 */
final readonly class RestoreClaimsAction
{
    /**
     * @param array<int, string> $uuids
     * @return int claims restored; unknown, active and unreachable ids are skipped
     */
    public function execute(array $uuids, User $actor): int
    {
        return DB::transaction(static function () use ($uuids, $actor): int {
            $claims = Claim::query()
                ->visibleTo($actor)
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->whereNotNull('deleted_at')
                ->whereIn('uuid', $uuids)
                ->get(['id', 'customer_id', 'property_id']);

            // Customers, then properties, each by key: the order every writer takes.
            $customerIds = $claims->pluck('customer_id')->filter()->unique()->sort()->values()->all();
            $propertyIds = $claims->pluck('property_id')->unique()->sort()->values()->all();

            $customers = Customer::query()->whereKey($customerIds)->orderBy('id')->sharedLock()->pluck('id');
            $properties = Property::query()->whereKey($propertyIds)->orderBy('id')->sharedLock()->pluck('id');

            if ($customers->count() !== count($customerIds) || $properties->count() !== count($propertyIds)) {
                throw ValidationException::withMessages([
                    'uuids' => 'Restore the property and the customer of these claims first.',
                ]);
            }

            return Claim::query()->visibleTo($actor)->restoreEach($uuids);
        }, attempts: 3);
    }
}
