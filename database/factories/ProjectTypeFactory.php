<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Portfolios\Models\ProjectType;
use Modules\ServiceCategories\Models\ServiceCategory;

/**
 * @extends Factory<ProjectType>
 */
class ProjectTypeFactory extends Factory
{
    /** @var class-string<ProjectType> */
    protected $model = ProjectType::class;

    /**
     * @return array{
     *     title: string,
     *     description: string,
     *     service_category_id: Factory<ServiceCategory>,
     *     user_id: null
     * }
     */
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'service_category_id' => ServiceCategory::factory(),
            'user_id' => null,
        ];
    }
}
