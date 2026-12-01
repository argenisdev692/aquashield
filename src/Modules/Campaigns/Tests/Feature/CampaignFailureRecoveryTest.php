<?php

declare(strict_types=1);

namespace Modules\Campaigns\Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignTaskRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignCostEstimator;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignEloquentModel;
use Modules\Campaigns\Infrastructure\Persistence\Eloquent\Models\CampaignSceneEloquentModel;
use Modules\Campaigns\Infrastructure\Queue\AssembleCampaignVideoJob;
use Modules\Campaigns\Infrastructure\Queue\GenerateSceneImageJob;
use Modules\Campaigns\Infrastructure\Queue\PollSceneVideoJob;
use Modules\Campaigns\Infrastructure\Queue\SubmitSceneVideoJob;
use RuntimeException;
use Tests\TestCase;

final class CampaignFailureRecoveryTest extends TestCase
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

    public function test_a_failed_image_job_marks_the_scene_failed(): void
    {
        $campaign = CampaignEloquentModel::factory()->approved()->create();
        $scene = $this->scene($campaign);

        (new GenerateSceneImageJob($campaign->uuid, $scene->uuid))->failed(new RuntimeException('provider down'));

        $this->assertSame('failed', $scene->refresh()->status);
    }

    public function test_a_failed_video_submit_marks_the_scene_and_campaign_failed(): void
    {
        $campaign = CampaignEloquentModel::factory()->approved()->create();
        $scene = $this->scene($campaign);

        (new SubmitSceneVideoJob($campaign->uuid, $scene->uuid))->failed(new RuntimeException('provider down'));

        $this->assertSame('failed', $scene->refresh()->status);
        $this->assertSame('failed', $campaign->refresh()->status->value);
    }

    public function test_a_failed_video_poll_marks_the_task_scene_and_campaign_failed(): void
    {
        $campaign = CampaignEloquentModel::factory()->approved()->create();
        $scene = $this->scene($campaign);

        $task = app(CampaignTaskRepositoryPort::class)->createOrGet(
            $campaign->uuid,
            $scene->uuid,
            'video',
            'kling',
            'recovery-test',
            [],
        );

        (new PollSceneVideoJob($task->uuid))->failed(new RuntimeException('poll down'));

        $this->assertSame('failed', $scene->refresh()->status);
        $this->assertSame('failed', $campaign->refresh()->status->value);
        $this->assertDatabaseHas('campaign_generation_tasks', [
            'uuid' => $task->uuid,
            'status' => 'failed',
        ]);
    }

    public function test_a_failed_asset_can_be_retried_without_regenerating_the_script(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();
        $campaign = CampaignEloquentModel::factory()->approved()->create([
            'created_by' => $admin->id,
            'status' => 'failed',
        ]);
        $scene = $this->scene($campaign);

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/scenes/{$scene->uuid}/image", ['force' => 1])
            ->assertRedirect();

        $this->assertSame('assets_generating', $campaign->refresh()->status->value);
        Queue::assertPushed(GenerateSceneImageJob::class);
    }

    public function test_a_failed_assembly_can_be_retried_from_the_failed_state(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();
        $campaign = CampaignEloquentModel::factory()->approved()->create([
            'created_by' => $admin->id,
            'status' => 'failed',
        ]);
        $scene = $this->scene($campaign);

        app(CampaignAssetRepositoryPort::class)->createForScene($campaign->uuid, $scene->uuid, [
            'type' => 'video',
            'status' => 'ready',
            'disk' => 'r2',
            'path' => 'campaigns/'.$campaign->uuid.'/scenes/'.$scene->uuid.'/clip.mp4',
            'mime' => 'video/mp4',
            'bytes' => 1024,
        ]);

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/assemble")
            ->assertRedirect();

        $this->assertSame('assembly_pending', $campaign->refresh()->status->value);
        Queue::assertPushed(AssembleCampaignVideoJob::class);
    }

    public function test_a_failed_video_can_be_retried_through_gate_two(): void
    {
        Queue::fake();
        $admin = $this->superAdmin();
        $campaign = CampaignEloquentModel::factory()->approved()->create([
            'created_by' => $admin->id,
            'status' => 'failed',
        ]);
        $scene = $this->scene($campaign);

        $assets = app(CampaignAssetRepositoryPort::class);
        $assets->createForScene($campaign->uuid, $scene->uuid, [
            'type' => 'image',
            'status' => 'ready',
            'disk' => 'r2',
            'path' => 'campaigns/'.$campaign->uuid.'/scenes/'.$scene->uuid.'/image.webp',
            'mime' => 'image/webp',
            'bytes' => 1024,
        ]);
        $assets->createForScene($campaign->uuid, $scene->uuid, [
            'type' => 'voiceover',
            'status' => 'ready',
            'disk' => 'r2',
            'path' => 'campaigns/'.$campaign->uuid.'/scenes/'.$scene->uuid.'/voice.mp3',
            'mime' => 'audio/mpeg',
            'bytes' => 1024,
        ]);

        $scenes = app(CampaignSceneRepositoryPort::class)->forCampaign($campaign->uuid);
        $record = app(CampaignRepositoryPort::class)->findByUuid($campaign->uuid);
        $this->assertNotNull($record);
        $estimate = app(CampaignCostEstimator::class)->estimate($record, $scenes);

        $this->actingAs($admin)
            ->post("/campaigns/{$campaign->uuid}/video/generate", [
                'confirm' => 1,
                'expected_hash' => $estimate->hash,
            ])
            ->assertRedirect();

        $this->assertSame('video_generation_pending', $campaign->refresh()->status->value);
        Queue::assertPushed(SubmitSceneVideoJob::class);
    }
}
