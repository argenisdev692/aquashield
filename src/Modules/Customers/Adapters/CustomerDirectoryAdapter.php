<?php

declare(strict_types=1);

namespace Modules\Customers\Adapters;

use Modules\Customers\Actions\SaveCustomerAction;
use Modules\Customers\Models\Customer;
use Modules\Customers\Support\CustomerValidation;
use Shared\Domain\Ports\CustomerDirectory;
use Shared\Domain\ValueObjects\ContactCard;

/** Customers as other modules see them; bound in `SharedServiceProvider`. */
final readonly class CustomerDirectoryAdapter implements CustomerDirectory
{
    public function __construct(private SaveCustomerAction $save) {}

    public function inputRules(): array
    {
        return CustomerValidation::rules();
    }

    public function normalizeInput(array $input): array
    {
        return CustomerValidation::normalize($input);
    }

    public function options(?string $search, bool $withContact, int $limit = 20): array
    {
        $options = [];

        foreach (Customer::options($search, $withContact, $limit) as $option) {
            $options[$option->value] = $option->label;
        }

        return $options;
    }

    public function find(string $uuid): ?ContactCard
    {
        $customer = Customer::query()
            ->where('uuid', $uuid)
            ->sharedLock()
            ->first(['id', 'uuid', 'first_name', 'last_name', 'email', 'cell_phone']);

        return $customer === null ? null : $this->card($customer);
    }

    public function create(array $attributes, ?int $actorId): ContactCard
    {
        return $this->card($this->save->execute($attributes, actorId: $actorId));
    }

    private function card(Customer $customer): ContactCard
    {
        return new ContactCard(
            id: $customer->id,
            uuid: $customer->uuid,
            firstName: $customer->first_name,
            lastName: $customer->last_name,
            email: $customer->email,
            cellPhone: $customer->getAttributes()['cell_phone'] ?? null,
        );
    }
}
