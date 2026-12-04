<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\ServiceCategories\Models\ServiceCategory;

/**
 * @extends Factory<ServiceCategory>
 */
class ServiceCategoryFactory extends Factory
{
    /** @var class-string<ServiceCategory> */
    protected $model = ServiceCategory::class;

    /**
     * @return array{
     *     category: string,
     *     type: string,
     *     user_id: null
     * }
     */
    public function definition(): array
    {
        return [
            'category' => fake()->unique()->words(3, true),
            'type' => fake()->words(2, true),
            'user_id' => null,
        ];
    }
}
