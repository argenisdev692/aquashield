<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\EmailData\Models\EmailData;

/**
 * @extends Factory<EmailData>
 */
class EmailDataFactory extends Factory
{
    /** @var class-string<EmailData> */
    protected $model = EmailData::class;

    /**
     * @return array{
     *     email: string,
     *     phone: string,
     *     type: string,
     *     description: string,
     *     user_id: null
     * }
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+1888'.fake()->numerify('#######'),
            'type' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'user_id' => null,
        ];
    }
}
