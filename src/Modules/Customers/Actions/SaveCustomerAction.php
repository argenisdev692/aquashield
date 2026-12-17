<?php

declare(strict_types=1);

namespace Modules\Customers\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Models\Customer;
use Modules\Customers\Support\StaleEditRule;

/**
 * The only create and update path of a customer, web and API. The validation
 * rule catches a taken e-mail early; the partial unique index catches the
 * request that raced it, and this turns that error into the same 422.
 */
final readonly class SaveCustomerAction
{
    /**
     * @param array<string, mixed> $attributes validated input
     * @param string|null $uuid the customer to update, null to create one
     * @param int|null $actorId the signed-in user, recorded on create only
     * @param string|null $seenUpdatedAt the `updated_at` the editor read, see `StaleEditRule`
     */
    public function execute(array $attributes, ?string $uuid = null, ?int $actorId = null, ?string $seenUpdatedAt = null): Customer
    {
        try {
            // The model is built inside the closure: a deadlock retry must not
            // reuse one that already believes it was written.
            return DB::transaction(static function () use ($attributes, $uuid, $actorId, $seenUpdatedAt): Customer {
                $customer = $uuid === null
                    ? new Customer
                    : Customer::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();

                if ($uuid === null) {
                    $customer->created_by_id = $actorId;
                }

                StaleEditRule::assertUnchanged($customer->updated_at, $seenUpdatedAt);

                $customer->fill($attributes)->save();

                return $customer;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This e-mail already belongs to another customer.']);
        }
    }
}
