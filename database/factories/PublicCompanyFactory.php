<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\PublicCompanies\Models\PublicCompany;

/**
 * @extends Factory<PublicCompany>
 */
class PublicCompanyFactory extends Factory
{
    /** @var class-string<PublicCompany> */
    protected $model = PublicCompany::class;

    /**
     * @return array{
     *     public_company_name: string,
     *     unit: string,
     *     address: string,
     *     phone: string,
     *     email: string,
     *     website: string,
     *     user_id: null
     * }
     */
    public function definition(): array
    {
        return [
            'public_company_name' => fake()->unique()->words(3, true),
            'unit' => fake()->words(2, true),
            'address' => fake()->words(2, true),
            'phone' => '+1888'.fake()->numerify('#######'),
            'email' => fake()->unique()->safeEmail(),
            'website' => 'https://'.fake()->domainName(),
            'user_id' => null,
        ];
    }
}
