<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Portfolios\Enums\PortfolioStatus;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\ProjectType;

/**
 * @extends Factory<Portfolio>
 */
class PortfolioFactory extends Factory
{
    /** @var class-string<Portfolio> */
    protected $model = Portfolio::class;

    /**
     * @return array{
     *     title: string,
     *     description: string,
     *     status: PortfolioStatus,
     *     project_type_id: Factory<ProjectType>,
     *     user_id: null
     * }
     */
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->words(4, true),
            'description' => fake()->sentence(),
            'status' => PortfolioStatus::Active,
            'project_type_id' => ProjectType::factory(),
            'user_id' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['status' => PortfolioStatus::Inactive]);
    }

    public function withoutProjectType(): static
    {
        return $this->state(['project_type_id' => null]);
    }
}
