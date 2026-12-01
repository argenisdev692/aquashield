<?php

declare(strict_types=1);

namespace Modules\Campaigns\Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignImageGeneratorPort;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignSceneEloquentModel;
use Modules\Campaigns\Infrastructure\Queue\GenerateCampaignJob;
use Modules\Campaigns\Infrastructure\Queue\GenerateSceneImageJob;
use Tests\TestCase;

final class CampaignStudioTest extends TestCase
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

    /**
     * @return array<string, mixed>
     */
    private function briefPayload(array $overrides = []): array
    {
        return [
            'topic' => 'Storm and hail damage — Houston',
            'brief' => 'Homeowners in Houston need a free roof inspection after the recent hail storms. We handle the insurance claim, the repair and the mold remediation.',
            'service' => 'Roof repair and water damage restoration',
            'offer' => 'Free inspection',
            'audience' => 'Homeowners in Houston',
            'business_goal' => 'leads',
            'brand_voice' => 'professional',
            'funnel_stage' => 'bofu',
            'language' => 'es',
            'platform' => 'both',
            'ad_format' => 'reel',
            'aspect_ratio' => '9:16',
            'target_duration' => 30,
            'provider' => 'openai',
            ...$overrides,
        ];
    }

    private function scene(CampaignEloquentModel $campaign): CampaignSceneEloquentModel
    {
        return CampaignSceneEloquentModel::query()->create([
            'campaign_id' => $campaign->id,
            'scene_number' => 1,
            'start_time' => 0,
            'end_time' => 10,
            'duration' => 10,
            'voiceover' => 'A storm just hit your roof.',
            'visual_description' => 'A contractor inspecting a hail-damaged roof.',
            'image_prompt' => 'A contractor on a roof after a hail storm, natural light, photorealistic.',
            'video_prompt' => 'Slow push-in on the damaged shingles, the contractor turns to camera.',
            'on_screen_text' => 'Free inspection',
            'transition' => 'cut',
        ]);
    }

    public function test_guest_is_redirected_and_a_viewer_without_permission_is_forbidden(): void
    {
        $this->get('/campaigns')->assertRedirect('/login');

        $plain = User::factory()->create();
        $plain->assignRole('USER');

        $this->actingAs($plain)->get('/campaigns')->assertForbidden();
    }

    public function test_a_non_owner_cannot_open_or_edit_another_users_campaign(): void
    {
        $owner = User::factory()->create();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['VIEW_CAMPAIGNS', 'UPDATE_CAMPAIGNS']);

        $campaign = CampaignEloquentModel::factory()->ready()->create(['created_by' => $owner->id]);
        $originalTopic = $campaign->topic;

        $this->actingAs($viewer)
            ->get("/campaigns/{$campaign->uuid}/studio")
            ->assertForbidden();

        $this->actingAs($viewer)
            ->put("/campaigns/{$campaign->uuid}", [
                'headline' => 'Hijacked',
                'primary_text' => 'Hijacked body',
                'description' => null,
                'call_to_action' => 'GET_QUOTE',
                'hashtags' => [],
                'lead_form_questions' => [],
                'status' => 'script_review',
            ])
            ->assertForbidden();

        $this->assertSame($originalTopic, $campaign->refresh()->topic);
    }

    public function test_a_non_owner_cannot_delete_a_scene_through_their_own_campaign(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $attacker->givePermissionTo(['VIEW_CAMPAIGNS', 'UPDATE_CAMPAIGNS']);

        $victimCampaign = CampaignEloquentModel::factory()->ready()->create(['created_by' => $owner->id]);
        $victimScene = $this->scene($victimCampaign);

        $attackerCampaign = CampaignEloquentModel::factory()->ready()->create(['created_by' => $attacker->id]);
        $ownScene = $this->scene($attackerCampaign);

        $this->actingAs($attacker)
            ->delete("/campaigns/{$attackerCampaign->uuid}/scenes/{$victimScene->uuid}")
            ->assertNotFound();

        $this->assertDatabaseHas('campaign_scenes', ['uuid' => $victimScene->uuid]);

        $this->actingAs($attacker)
            ->delete("/campaigns/{$attackerCampaign->uuid}/scenes/{$ownScene->uuid}")
            ->assertRedirect();

        $this->assertDatabaseMissing('campaign_scenes', ['uuid' => $ownScene->uuid]);
    }

    public function test_store_creates_a_campaign_and_redirects_to_the_studio(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();

        $response = $this->actingAs($admin)->post('/campaigns', $this->briefPayload());

        $campaign = CampaignEloquentModel::query()->latest('id')->firstOrFail();

        $response->assertRedirect("/campaigns/{$campaign->uuid}/studio");
        $this->assertSame('script_generating', $campaign->status->value);
        $this->assertSame($admin->id, $campaign->created_by);
        Queue::assertPushed(GenerateCampaignJob::class);
    }

    public function test_approval_requires_confirmation_and_records_the_script_revision(): void
    {
        $admin = $this->superAdmin();
        $campaign = CampaignEloquentModel::factory()->ready()->create(['created_by' => $admin->id]);

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/approve")
            ->assertSessionHasErrors('confirm');

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/approve", ['confirm' => 1])
            ->assertRedirect();

        $campaign->refresh();

        $this->assertSame('script_approved', $campaign->status->value);
        $this->assertSame(1, $campaign->approved_script_version);
        $this->assertNotNull($campaign->approved_at);
        $this->assertDatabaseHas('activity_log', ['event' => 'campaigns.script_approved']);
    }

    public function test_publish_is_rejected_until_the_script_is_approved(): void
    {
        $admin = $this->superAdmin();
        $campaign = CampaignEloquentModel::factory()->ready()->create(['created_by' => $admin->id]);

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/publish", ['confirm' => 1])
            ->assertSessionHasErrors('approval');

        $this->assertSame('script_review', $campaign->refresh()->status->value);

        $this->actingAs($admin)->post("/campaigns/{$campaign->uuid}/approve", ['confirm' => 1]);
        $this->actingAs($admin)->post("/campaigns/{$campaign->uuid}/publish", ['confirm' => 1]);

        $this->assertSame('published', $campaign->refresh()->status->value);
    }

    public function test_asset_generation_is_skipped_before_gate_one(): void
    {
        $admin = $this->superAdmin();
        $campaign = CampaignEloquentModel::factory()->ready()->create(['created_by' => $admin->id]);
        $scene = $this->scene($campaign);

        $this->mock(CampaignImageGeneratorPort::class, function ($mock): void {
            $mock->shouldNotReceive('generate');
        });

        app()->call([new GenerateSceneImageJob($campaign->uuid, $scene->uuid), 'handle']);

        $this->assertDatabaseCount('campaign_assets', 0);
    }

    public function test_editing_a_scene_bumps_the_version_and_revokes_approval(): void
    {
        $admin = $this->superAdmin();
        $campaign = CampaignEloquentModel::factory()->approved()->create([
            'created_by' => $admin->id,
            'ad_format' => 'reel',
        ]);
        $scene = $this->scene($campaign);

        $this->actingAs($admin)
            ->patch("/campaigns/{$campaign->uuid}/scenes/{$scene->uuid}", [
                'duration' => 10,
                'voiceover' => 'A different hook.',
                'visual_description' => 'A different visual.',
                'image_prompt' => 'A different image prompt.',
                'video_prompt' => 'A different video prompt.',
                'on_screen_text' => 'New text',
                'transition' => 'cut',
            ])
            ->assertRedirect();

        $campaign->refresh();

        $this->assertSame(2, $campaign->script_version);
        $this->assertNull($campaign->approved_script_version);
        $this->assertNull($campaign->approved_storyboard_version);
        $this->assertSame('script_review', $campaign->status->value);
    }

    public function test_editing_the_voiceover_removes_the_stale_audio_asset(): void
    {
        $admin = $this->superAdmin();
        $campaign = CampaignEloquentModel::factory()->approved()->create([
            'created_by' => $admin->id,
            'ad_format' => 'reel',
        ]);
        $scene = $this->scene($campaign);

        app(CampaignAssetRepositoryPort::class)->createForScene($campaign->uuid, $scene->uuid, [
            'type' => 'voiceover',
            'status' => 'ready',
            'disk' => 'r2',
            'path' => 'campaigns/'.$campaign->uuid.'/scenes/'.$scene->uuid.'/voice-v1.mp3',
            'mime' => 'audio/mpeg',
            'bytes' => 1024,
        ]);
        app(CampaignAssetRepositoryPort::class)->createForScene($campaign->uuid, $scene->uuid, [
            'type' => 'voiceover',
            'status' => 'ready',
            'disk' => 'r2',
            'path' => 'campaigns/'.$campaign->uuid.'/scenes/'.$scene->uuid.'/voice-v2.mp3',
            'mime' => 'audio/mpeg',
            'bytes' => 1024,
        ]);

        $this->actingAs($admin)
            ->patch("/campaigns/{$campaign->uuid}/scenes/{$scene->uuid}", [
                'duration' => 10,
                'voiceover' => 'A completely new narration line.',
                'visual_description' => 'A contractor inspecting a hail-damaged roof.',
                'image_prompt' => 'A contractor on a roof after a hail storm, natural light, photorealistic.',
                'video_prompt' => 'Slow push-in on the damaged shingles, the contractor turns to camera.',
                'on_screen_text' => 'Free inspection',
                'transition' => 'cut',
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('campaign_assets', [
            'scene_id' => $scene->id,
            'type' => 'voiceover',
        ]);
    }

    public function test_captions_are_served_as_webvtt_to_the_owner_only(): void
    {
        $admin = $this->superAdmin();
        $campaign = CampaignEloquentModel::factory()->approved()->create([
            'created_by' => $admin->id,
            'ad_format' => 'reel',
        ]);
        $scene = $this->scene($campaign);

        $response = $this->actingAs($admin)->get("/campaigns/{$campaign->uuid}/captions");

        $response->assertOk();
        $this->assertSame('text/vtt; charset=UTF-8', $response->headers->get('content-type'));
        $this->assertStringContainsString("WEBVTT\n\n1\n", (string) $response->getContent());
        $this->assertStringContainsString('Free inspection', (string) $response->getContent());

        $this->actingAs($admin)
            ->get("/campaigns/{$campaign->uuid}/captions?scene={$scene->uuid}")
            ->assertOk()
            ->assertSee('A storm just hit your roof.');

        $this->actingAs($admin)
            ->get('/campaigns/'.$campaign->uuid.'/captions?scene='.Str::uuid7())
            ->assertNotFound();

        $viewer = User::factory()->create();
        $viewer->givePermissionTo('VIEW_CAMPAIGNS');

        $this->actingAs($viewer)
            ->get("/campaigns/{$campaign->uuid}/captions")
            ->assertForbidden();
    }
}
