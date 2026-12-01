<?php

declare(strict_types=1);

namespace Modules\Campaigns\Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Campaigns\Data\GenerateCampaignData;
use Modules\Campaigns\Domain\Services\CampaignQualityEvaluator;
use Modules\Campaigns\Infrastructure\Ai\EvaluateCampaignAgent;
use Modules\Campaigns\Infrastructure\Ai\GenerateCampaignAgent;
use Modules\Campaigns\Infrastructure\Ai\SuggestCampaignTopicsAgent;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;
use Modules\Campaigns\Infrastructure\Queue\GenerateCampaignJob;
use Modules\SocialMedia\Tests\Feature\SocialMediaAiAssistTest;
use Tests\TestCase;

/**
 * Tavily is not faked explicitly — its API key is unset in the testing
 * environment, so the adapter short-circuits (empty research) without any
 * HTTP call, same convention as
 * {@see SocialMediaAiAssistTest}.
 */
final class CampaignAiAssistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('SUPER_ADMIN');

        return $admin;
    }

    public function test_suggest_topics_returns_ten_ideas_classified_by_funnel_stage(): void
    {
        SuggestCampaignTopicsAgent::fake([
            [
                'niche_analysis' => [
                    'target_audience' => 'SMB owners',
                    'key_pain_points' => ['slow lead response'],
                    'trending_topics' => ['AI-assisted follow-up'],
                    'tavily_insights' => [],
                ],
                'campaign_topics' => array_map(static fn (int $i): array => [
                    'title' => "Angle {$i}",
                    'angle' => 'angle',
                    'hook' => 'hook',
                    'platform' => 'facebook',
                    'estimated_virality' => 70,
                    'estimated_engagement' => 'high',
                    'estimated_roi' => 65,
                    'estimated_lead_potential' => 68,
                    'difficulty' => 'easy',
                    'why_it_works' => 'timely offer',
                    'key_trend' => 'trend',
                    'suggested_format' => 'lead_form',
                    'content_type' => 'promotional',
                    'funnel_stage' => $i <= 6 ? 'tofu' : ($i <= 8 ? 'mofu' : ($i === 9 ? 'bofu' : 'loyalty')),
                ], range(1, 10)),
            ],
        ]);

        $admin = $this->superAdmin();

        $this->actingAs($admin)
            ->postJson('/campaigns/ai/suggest-topics', ['provider' => 'openai', 'language' => 'en'])
            ->assertOk()
            ->assertJsonCount(10, 'data')
            ->assertJsonPath('data.9.funnel_stage', 'loyalty');

        $this->assertDatabaseHas('activity_log', [
            'event' => 'campaigns.ai.topics_suggested',
            'causer_id' => $admin->id,
        ]);
    }

    public function test_generate_campaign_dispatches_the_quality_loop_job(): void
    {
        Queue::fake();

        $this->actingAs($this->superAdmin())
            ->postJson('/campaigns/ai/generate-campaign', [
                'topic' => 'Spring lead-gen push',
                'provider' => 'openai',
                'language' => 'en',
                'business_goal' => 'leads',
                'brand_voice' => 'professional',
                'funnel_stage' => 'bofu',
                'platform' => 'both',
                'ad_format' => 'lead_form',
                'generate_images' => false,
            ])
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'script_generating');

        $this->assertDatabaseHas('campaigns', [
            'topic' => 'Spring lead-gen push',
            'status' => 'script_generating',
        ]);

        Queue::assertPushed(GenerateCampaignJob::class);
    }

    public function test_quality_loop_job_persists_a_ready_campaign_on_first_pass(): void
    {
        GenerateCampaignAgent::fake([$this->passingAttempt()]);
        EvaluateCampaignAgent::fake([$this->verdict()]);

        $campaign = CampaignEloquentModel::factory()->create(['status' => 'script_generating']);

        $job = new GenerateCampaignJob($campaign->uuid, $this->generationData($campaign));

        app()->call([$job, 'handle']);

        $campaign->refresh();
        $this->assertSame('script_review', $campaign->status->value);
        $this->assertTrue($campaign->all_scores_pass);
        $this->assertSame(1, $campaign->iterations_required);
        $this->assertFalse($campaign->quality_warning);
        $this->assertSame('Generated headline', $campaign->headline);
        $this->assertSame('high', $campaign->success_probability_label);
    }

    public function test_quality_loop_job_persists_video_package_for_reel_format(): void
    {
        GenerateCampaignAgent::fake([$this->passingAttempt(withVideo: true)]);
        EvaluateCampaignAgent::fake([$this->verdict()]);

        $campaign = CampaignEloquentModel::factory()->create(['status' => 'script_generating', 'ad_format' => 'reel']);

        $job = new GenerateCampaignJob(
            $campaign->uuid,
            GenerateCampaignData::from([
                'topic' => $campaign->topic,
                'provider' => 'openai',
                'language' => 'en',
                'business_goal' => 'awareness',
                'brand_voice' => 'trendy',
                'funnel_stage' => 'tofu',
                'platform' => 'instagram',
                'ad_format' => 'reel',
                'generate_images' => false,
                'city' => 'Madrid',
                'country' => 'Spain',
            ]),
        );

        app()->call([$job, 'handle']);

        $campaign->refresh();
        $this->assertSame('script_review', $campaign->status->value);
        $instagram = $campaign->platforms['instagram'] ?? [];
        $this->assertIsArray($instagram['video_package'] ?? null);
        $this->assertSame(15, $instagram['video_package']['target_duration_seconds'] ?? null);
        $this->assertSame('ugc_native', $instagram['video_package']['creative_style'] ?? null);
        $this->assertNotEmpty($instagram['video_package']['scenes'] ?? []);
    }

    /**
     * The script job persists the validated storyboard rows, but never calls
     * an image/TTS provider. Those are dispatched only after Gate 1.
     */
    public function test_quality_loop_job_persists_the_storyboard_without_generating_media(): void
    {
        GenerateCampaignAgent::fake([$this->passingAttempt(withVideo: true)]);
        EvaluateCampaignAgent::fake([$this->verdict()]);

        $campaign = CampaignEloquentModel::factory()->create(['status' => 'script_generating', 'ad_format' => 'reel']);

        app()->call([new GenerateCampaignJob($campaign->uuid, $this->generationData($campaign, 'reel')), 'handle']);

        $this->assertDatabaseCount('campaign_scenes', 3);
        $this->assertDatabaseHas('campaign_scenes', [
            'campaign_id' => $campaign->id,
            'scene_number' => 1,
            'start_time' => 0,
            'end_time' => 3,
        ]);
        $this->assertDatabaseCount('campaign_assets', 0);
    }

    /**
     * The writer no longer grades itself: its schema has no `scores` key at
     * all, so a run in which only the writer is faked cannot produce a passing
     * campaign — the independent judge has to speak.
     */
    public function test_scores_come_from_the_independent_judge_not_the_writer(): void
    {
        GenerateCampaignAgent::fake(array_fill(0, CampaignQualityEvaluator::MAX_ITERATIONS, $this->passingAttempt()));
        EvaluateCampaignAgent::fake(array_fill(0, CampaignQualityEvaluator::MAX_ITERATIONS, $this->verdict(passing: false)));

        $campaign = CampaignEloquentModel::factory()->create(['status' => 'script_generating']);

        app()->call([new GenerateCampaignJob($campaign->uuid, $this->generationData($campaign)), 'handle']);

        $campaign->refresh();

        $this->assertFalse($campaign->all_scores_pass);
        $this->assertSame(42, $campaign->audience_fit_score);
        $this->assertSame('low', $campaign->success_probability_label);
        $this->assertSame('script_review', $campaign->status->value);
    }

    public function test_ai_endpoints_are_gated_by_create_permission(): void
    {
        $plain = User::factory()->create();
        $plain->assignRole('USER');

        $this->actingAs($plain)
            ->postJson('/campaigns/ai/suggest-topics', ['provider' => 'openai', 'language' => 'en'])
            ->assertForbidden();
    }

    /**
     * @return array<string, mixed>
     */
    private function passingAttempt(bool $withVideo = false): array
    {
        $videoPackage = [
            'scenes' => [
                [
                    'scene_number' => 1,
                    'start_time' => 0,
                    'end_time' => 3,
                    'duration' => 3,
                    'voiceover' => 'Your leads go cold in under an hour.',
                    'visual_description' => 'Phone-camera UGC close-up, native Reels framing.',
                    'image_prompt' => 'A contractor filming a phone close-up in a storm-damaged living room, natural window light.',
                    'video_prompt' => 'Slow push-in on the phone, the contractor turns to camera.',
                    'on_screen_text' => 'Stop scrolling',
                    'transition' => 'cut',
                ],
                [
                    'scene_number' => 2,
                    'start_time' => 3,
                    'end_time' => 10,
                    'duration' => 7,
                    'voiceover' => 'Slow follow-up is killing your pipeline in this market.',
                    'visual_description' => 'Creator pointing at a CRM delay chart overlay.',
                    'image_prompt' => 'A marketer at a desk pointing at a simple chart on a laptop, warm office light.',
                    'video_prompt' => 'Handheld pan from the marketer to the chart, slight zoom.',
                    'on_screen_text' => 'Slow follow-up',
                    'transition' => 'whip pan',
                ],
                [
                    'scene_number' => 3,
                    'start_time' => 10,
                    'end_time' => 15,
                    'duration' => 5,
                    'voiceover' => 'Learn the playbook that fixed ours.',
                    'visual_description' => 'Lo-fi end card with soft CTA text space.',
                    'image_prompt' => 'A clean end-card background with soft light and empty space for a CTA, no text.',
                    'video_prompt' => 'Static end card, subtle grain, gentle fade in.',
                    'on_screen_text' => 'Learn more',
                    'transition' => 'fade',
                ],
            ],
            'clean_script' => 'Your leads go cold in under an hour. Slow follow-up is killing your pipeline in this market. Learn the playbook that fixed ours.',
            'sound_suggestion' => 'Punchy tech beat with hard cut on hook — search CapCut for "ad hook whoosh"',
            'target_duration_seconds' => 15,
            'creative_style' => 'ugc_native',
        ];

        $platform = static fn (): array => array_filter([
            'adapted_primary_text' => 'Adapted primary text.',
            'character_count' => 120,
            'headline' => 'Short headline',
            'description' => 'Short description',
            'hashtags' => ['#leads'],
            'image_concept' => ['title' => 'Short Title', 'visual' => 'a glowing lead-form icon'],
            'video_package' => $withVideo ? $videoPackage : null,
        ], static fn ($v): bool => $v !== null);

        return [
            'content' => [
                'headline' => 'Generated headline',
                'primary_text' => 'Generated primary text.',
                'description' => 'Generated description.',
                'call_to_action' => 'GET_QUOTE',
                'hashtags' => ['#leads', '#metaads'],
                'lead_form_questions' => ['What is your budget range?'],
                'targeting_suggestions' => ['Lookalike of existing customers'],
            ],
            'platforms' => [
                'facebook' => $platform(),
                'instagram' => $platform(),
            ],
            'cover_image_concept' => ['title' => 'Short Title', 'visual' => 'a glowing lead-form icon'],
            'research_sources' => [],
            'tavily_data_used' => [],
        ];
    }

    /**
     * The INDEPENDENT judge's verdict — a separate agent on a separate
     * provider. `$passing = false` produces a verdict that fails every
     * threshold, which is how the loop is driven past iteration 1.
     *
     * @return array<string, mixed>
     */
    private function verdict(bool $passing = true): array
    {
        $score = static fn (int $value, array $factors): array => [
            'value' => $value,
            'factors' => $factors,
            'explanation' => 'Lead with the 3-hour response-time stat instead of a benefit claim.',
        ];

        $shift = $passing ? 0 : -40;

        return [
            'scores' => [
                'audience_fit_score' => $score(82 + $shift, ['audience_alignment' => 85, 'niche_specificity' => 78, 'pain_point_accuracy' => 83, 'brand_fit' => 80, 'geographic_relevance' => 84]),
                'virality_score' => $score(76 + $shift, ['hook_strength' => 82, 'shareability' => 74, 'timing' => 71, 'emotional_trigger' => 77]),
                'roi_potential_score' => $score(74 + $shift, ['cta_strength' => 75, 'value_proposition' => 73, 'conversion_potential' => 74]),
                'lead_quality_score' => $score(78 + $shift, ['qualifying_power' => 80, 'targeting_specificity' => 76, 'pre_qualification' => 78, 'form_relevance' => 77]),
                'trend_relevance_score' => $score(79 + $shift, ['current_trend' => 81, 'timeliness' => 77, 'platform_format' => 79]),
            ],
            'optimization_suggestions' => ['Add one more proof point.'],
            'ai_detection_risk' => ['value' => 15, 'label' => 'low', 'explanation' => 'Reads as human-written.'],
        ];
    }

    private function generationData(CampaignEloquentModel $campaign, string $adFormat = 'lead_form', bool $generateImages = false): GenerateCampaignData
    {
        return GenerateCampaignData::from([
            'topic' => $campaign->topic,
            'provider' => 'openai',
            'language' => 'en',
            'business_goal' => 'leads',
            'brand_voice' => 'professional',
            'funnel_stage' => 'bofu',
            'platform' => 'both',
            'ad_format' => $adFormat,
            'generate_images' => $generateImages,
        ]);
    }
}
