<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaIdeaEloquentModel;

/**
 * @extends Factory<SocialMediaIdeaEloquentModel>
 */
final class SocialMediaIdeaFactory extends Factory
{
    protected $model = SocialMediaIdeaEloquentModel::class;

    public function definition(): array
    {
        return [
            'niche' => 'water damage restoration',
            'title' => fake()->sentence(6),
            'angle' => fake()->sentence(),
            'hook' => fake()->sentence(),
            'key_trend' => '2026 storm season',
            'audience' => 'Homeowners in Houston',
            'platform' => fake()->randomElement(['linkedin', 'instagram', 'facebook', 'tiktok']),
            'funnel_stage' => fake()->randomElement(['tofu', 'mofu', 'bofu']),
            'business_goal' => 'awareness',
            'source' => 'manual',
            'created_by' => User::factory(),
        ];
    }

    public function ai(): static
    {
        return $this->state(fn (): array => ['source' => 'ai']);
    }
}
