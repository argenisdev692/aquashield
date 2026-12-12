<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;

/**
 * @extends Factory<CustomerProperty>
 */
class CustomerPropertyFactory extends Factory
{
    /** @var class-string<CustomerProperty> */
    protected $model = CustomerProperty::class;

    /**
     * @return array{customer_id: Factory<Customer>, property_id: Factory<Property>, role: PropertyRole}
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'property_id' => Property::factory(),
            'role' => PropertyRole::Owner,
        ];
    }

    public function role(PropertyRole $role): static
    {
        return $this->state(['role' => $role]);
    }
}
