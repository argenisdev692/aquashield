<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\InsuranceCompanies\Models\InsuranceCompany;

/**
 * @extends Factory<InsuranceCompany>
 */
class InsuranceCompanyFactory extends Factory
{
    /** @var class-string<InsuranceCompany> */
    protected $model = InsuranceCompany::class;

    /**
     * @return array{
     *     insurance_company_name: string,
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
            'insurance_company_name' => fake()->unique()->words(3, true),
            'address' => fake()->words(2, true),
            'phone' => '+1888'.fake()->numerify('#######'),
            'email' => fake()->unique()->safeEmail(),
            'website' => 'https://'.fake()->domainName(),
            'user_id' => null,
        ];
    }
}
