<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Customers\Models\Property;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    /** @var class-string<Property> */
    protected $model = Property::class;

    /**
     * @return array{
     *     address: string,
     *     address_2: null,
     *     city: string,
     *     state: string,
     *     postal_code: string,
     *     country: string,
     *     latitude: string,
     *     longitude: string
     * }
     */
    public function definition(): array
    {
        return [
            'address' => fake()->unique()->streetAddress(),
            'address_2' => null,
            'city' => fake()->city(),
            'state' => fake()->randomElement(['TX', 'FL', 'CA', 'NY']),
            'postal_code' => fake()->postcode(),
            'country' => 'US',
            'latitude' => number_format(fake()->latitude(25, 48), 7, '.', ''),
            'longitude' => number_format(fake()->longitude(-122, -71), 7, '.', ''),
        ];
    }
}
