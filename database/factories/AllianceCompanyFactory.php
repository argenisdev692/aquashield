<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\AllianceCompanies\Models\AllianceCompany;

/**
 * @extends Factory<AllianceCompany>
 */
class AllianceCompanyFactory extends Factory
{
    /** @var class-string<AllianceCompany> */
    protected $model = AllianceCompany::class;

    /**
     * @return array{
     *     alliance_company_name: string,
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
            'alliance_company_name' => fake()->unique()->words(3, true),
            'address' => fake()->words(2, true),
            'phone' => '+1888'.fake()->numerify('#######'),
            'email' => fake()->unique()->safeEmail(),
            'website' => 'https://'.fake()->domainName(),
            'user_id' => null,
        ];
    }
}
