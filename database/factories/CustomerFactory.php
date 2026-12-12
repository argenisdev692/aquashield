<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Customers\Models\Customer;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /** @var class-string<Customer> */
    protected $model = Customer::class;

    /**
     * @return array{
     *     first_name: string,
     *     last_name: string,
     *     email: string,
     *     cell_phone: string,
     *     home_phone: null,
     *     occupation: string
     * }
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'cell_phone' => '+1'.fake()->numerify('713#######'),
            'home_phone' => null,
            'occupation' => fake()->jobTitle(),
        ];
    }
}
