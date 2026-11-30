<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaContentEloquentModel;

/**
 * @extends Factory<SocialMediaContentEloquentModel>
 */
final class SocialMediaContentFactory extends Factory
{
    protected $model = SocialMediaContentEloquentModel::class;

    public function definition(): array
    {
        return [
            'niche' => 'water damage restoration',
            'topic' => fake()->sentence(6),
            'angle' => fake()->sentence(),
            'hook' => fake()->sentence(),
            'key_trend' => '2026 storm season',
            'audience' => 'Homeowners in Houston',
            'business_goal' => 'awareness',
            'brand_voice' => 'professional',
            'funnel_stage' => 'tofu',
            'language' => 'en',
            'provider' => 'openai',
            'status' => 'draft',
            'headline' => null,
            'body' => null,
            'call_to_action' => null,
            'hashtags' => [],
            'platforms' => [],
            'cover_image_path' => null,
            'cover_image_prompt' => null,
            'scores' => null,
            'overall_score_avg' => null,
            'all_scores_pass' => false,
            'quality_warning' => false,
            'created_by' => User::factory(),
        ];
    }

    public function ready(): static
    {
        return $this->state(fn (): array => [
            'status' => 'ready',
            'headline' => fake()->sentence(6),
            'body' => fake()->paragraphs(2, true),
            'call_to_action' => 'Book a free inspection.',
            'hashtags' => ['#restoration', '#mold'],
            'platforms' => [],
            'overall_score_avg' => 88,
            'all_scores_pass' => true,
            'quality_warning' => false,
        ]);
    }

    public function published(): static
    {
        return $this->ready()->state(fn (): array => [
            'status' => 'published',
            'published_at' => now(),
        ]);
    }

    public function scheduled(): static
    {
        return $this->ready()->state(fn (): array => [
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay(),
        ]);
    }

    public function generating(): static
    {
        return $this->state(fn (): array => [
            'status' => 'generating',
        ]);
    }
}
