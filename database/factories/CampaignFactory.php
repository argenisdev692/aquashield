<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;

/**
 * @extends Factory<CampaignEloquentModel>
 */
final class CampaignFactory extends Factory
{
    protected $model = CampaignEloquentModel::class;

    public function definition(): array
    {
        return [
            'niche' => 'storm damage restoration',
            'topic' => fake()->sentence(6),
            'brief' => fake()->paragraph(),
            'service' => 'Storm damage roof repair',
            'offer' => 'Free inspection',
            'aspect_ratio' => '9:16',
            'target_duration' => 30,
            'angle' => fake()->sentence(),
            'hook' => fake()->sentence(),
            'key_trend' => '2026 storm season',
            'audience' => 'Homeowners in Houston',
            'business_goal' => 'leads',
            'brand_voice' => 'professional',
            'funnel_stage' => 'bofu',
            'platform' => 'both',
            'ad_format' => 'lead_form',
            'language' => 'en',
            'provider' => 'openai',
            'status' => 'draft',
            'headline' => null,
            'primary_text' => null,
            'description' => null,
            'call_to_action' => null,
            'hashtags' => [],
            'lead_form_questions' => [],
            'targeting_suggestions' => [],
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
            'status' => 'script_review',
            'headline' => fake()->sentence(6),
            'primary_text' => fake()->paragraphs(2, true),
            'description' => fake()->sentence(8),
            'call_to_action' => 'GET_QUOTE',
            'hashtags' => ['#restoration', '#stormdamage'],
            'lead_form_questions' => ['What is your timeline?'],
            'targeting_suggestions' => ['Homeowners in Houston, 35-65'],
            'overall_score_avg' => 88,
            'all_scores_pass' => true,
            'quality_warning' => false,
        ]);
    }

    public function approved(): static
    {
        return $this->ready()->state(fn (): array => [
            'status' => 'script_approved',
            'approved_script_version' => 1,
            'approved_storyboard_version' => 1,
            'approved_at' => now(),
            'approved_by' => null,
        ]);
    }

    public function published(): static
    {
        return $this->approved()->state(fn (): array => [
            'status' => 'published',
            'published_at' => now(),
        ]);
    }

    public function scheduled(): static
    {
        return $this->approved()->state(fn (): array => [
            'status' => 'scheduled',
            'scheduled_at' => now()->addDay(),
        ]);
    }

    public function generating(): static
    {
        return $this->state(fn (): array => [
            'status' => 'script_generating',
        ]);
    }
}
