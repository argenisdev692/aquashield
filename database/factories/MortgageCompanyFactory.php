<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\MortgageCompanies\Models\MortgageCompany;

/**
 * @extends Factory<MortgageCompany>
 */
class MortgageCompanyFactory extends Factory
{
    /** @var class-string<MortgageCompany> */
    protected $model = MortgageCompany::class;

    /**
     * @return array{
     *     mortgage_company_name: string,
     *     address: string,
     *     phone: string,
     *     email: string,
     *     website: string,
     *     source_url: string,
     *     verified_at: null,
     *     user_id: null
     * }
     */
    public function definition(): array
    {
        return [
            'mortgage_company_name' => fake()->unique()->words(3, true),
            'address' => fake()->words(2, true),
            'phone' => '+1888'.fake()->numerify('#######'),
            'email' => fake()->unique()->safeEmail(),
            'website' => 'https://'.fake()->domainName(),
            'source_url' => 'https://'.fake()->domainName(),
            'verified_at' => null,
            'user_id' => null,
        ];
    }
}
