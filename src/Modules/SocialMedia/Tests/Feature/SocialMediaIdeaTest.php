<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\SocialMedia\Infrastructure\Ai\SuggestSocialMediaTopicsAgent;
use Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models\SocialMediaIdeaEloquentModel;
use Tests\TestCase;

class SocialMediaIdeaTest extends TestCase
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

    public function test_guest_cannot_create_an_idea(): void
    {
        $this->postJson('/social-media/ideas', ['title' => 'Idea'])->assertUnauthorized();
    }

    public function test_user_without_permission_cannot_create_an_idea(): void
    {
        $user = User::factory()->create();
        $user->assignRole('USER');

        $this->actingAs($user)
            ->postJson('/social-media/ideas', ['title' => 'Idea'])
            ->assertForbidden();
    }

    public function test_title_and_enum_values_are_validated(): void
    {
        $this->actingAs($this->superAdmin())
            ->post('/social-media/ideas', [
                'title' => '',
                'platform' => 'myspace',
                'funnel_stage' => 'middle',
            ])
            ->assertSessionHasErrors(['title', 'platform', 'funnel_stage']);
    }

    public function test_a_manual_idea_is_persisted_with_the_caller_as_owner(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin)
            ->post('/social-media/ideas', [
                'title' => 'Why storm season is the best time to inspect a roof',
                'niche' => 'roofing',
                'platform' => 'linkedin',
                'funnel_stage' => 'tofu',
                'business_goal' => 'awareness',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('social_media_ideas', [
            'title' => 'Why storm season is the best time to inspect a roof',
            'source' => 'manual',
            'created_by' => $admin->id,
        ]);
    }

    public function test_ai_suggestions_are_persisted_when_requested(): void
    {
        SuggestSocialMediaTopicsAgent::fake([[
            'niche_analysis' => [
                'target_audience' => 'Homeowners',
                'key_pain_points' => [],
                'trending_topics' => [],
                'tavily_insights' => [],
            ],
            'viral_topics' => array_map(static fn (int $i): array => [
                'title' => "AI idea {$i}",
                'angle' => 'angle',
                'hook' => 'hook',
                'platform' => 'linkedin',
                'estimated_virality' => 75,
                'estimated_engagement' => 'high',
                'estimated_roi' => 70,
                'difficulty' => 'easy',
                'why_it_works' => 'timely',
                'key_trend' => 'storm season',
                'suggested_format' => 'post',
                'content_type' => 'educational',
                'funnel_stage' => 'tofu',
            ], range(1, 10)),
        ]]);

        $this->actingAs($this->superAdmin())
            ->postJson('/social-media/ai/suggest-topics', [
                'provider' => 'openai',
                'language' => 'en',
                'niche' => 'roofing',
                'persist' => true,
            ])
            ->assertOk()
            ->assertJsonCount(10, 'data');

        $this->assertDatabaseCount('social_media_ideas', 10);
        $this->assertDatabaseHas('social_media_ideas', [
            'source' => 'ai',
            'title' => 'AI idea 1',
        ]);
    }

    public function test_an_idea_cannot_be_changed_or_deleted_by_another_user(): void
    {
        $owner = $this->superAdmin();
        $other = $this->superAdmin();
        $idea = SocialMediaIdeaEloquentModel::factory()->create(['created_by' => $owner->id]);

        $this->actingAs($other)
            ->put("/social-media/ideas/{$idea->uuid}", ['title' => 'Changed'])
            ->assertNotFound();

        $this->actingAs($other)
            ->delete("/social-media/ideas/{$idea->uuid}")
            ->assertNotFound();

        $this->assertDatabaseHas('social_media_ideas', [
            'uuid' => $idea->uuid,
            'title' => $idea->title,
        ]);
    }

    public function test_the_owner_can_update_and_delete_an_idea(): void
    {
        $owner = $this->superAdmin();
        $idea = SocialMediaIdeaEloquentModel::factory()->create(['created_by' => $owner->id]);

        $this->actingAs($owner)
            ->put("/social-media/ideas/{$idea->uuid}", ['title' => 'Updated idea'])
            ->assertRedirect();

        $this->assertDatabaseHas('social_media_ideas', [
            'uuid' => $idea->uuid,
            'title' => 'Updated idea',
        ]);

        $this->actingAs($owner)
            ->delete("/social-media/ideas/{$idea->uuid}")
            ->assertRedirect();

        $this->assertDatabaseMissing('social_media_ideas', ['uuid' => $idea->uuid]);
    }

    public function test_the_create_page_renders_the_idea_bank(): void
    {
        $this->actingAs($this->superAdmin())
            ->get('/social-media/create')
            ->assertOk();
    }
}
