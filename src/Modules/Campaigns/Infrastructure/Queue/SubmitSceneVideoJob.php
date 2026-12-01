<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Queue;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignTaskRepositoryPort;
use Modules\Campaigns\Application\Ports\VideoGenerationPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignSceneStatus;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Models\SceneVideoRequest;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\StoragePort;
use Throwable;

/**
 * Submits one scene to Kling. Gate 2 is checked here as well as at the route:
 * a job that somehow reaches the queue without `video_approved_at` does not
 * spend money.
 */
#[Queue('ai')]
#[Tries(3)]
#[Backoff([30, 120])]
#[Timeout(60)]
final class SubmitSceneVideoJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $uniqueFor = 600;

    public function __construct(
        private readonly string $campaignUuid,
        private readonly string $sceneUuid,
        private readonly ?int $causerId = null,
    ) {}

    public function uniqueId(): string
    {
        return 'campaign-video-submit:'.$this->sceneUuid;
    }

    public function handle(
        CampaignRepositoryPort $campaigns,
        CampaignSceneRepositoryPort $scenes,
        CampaignTaskRepositoryPort $tasks,
        VideoGenerationPort $provider,
        CampaignWorkflow $workflow,
        StoragePort $storage,
        AuditPort $audit,
    ): void {
        $campaign = $campaigns->findByUuid($this->campaignUuid);
        $scene = $scenes->findByUuid($this->sceneUuid);

        if ($campaign === null || $scene === null || $scene->campaignUuid !== $campaign->uuid) {
            return;
        }

        if (! $campaign->isScriptApproved() || $campaign->videoApprovedAt === null) {
            return;
        }

        if (! in_array($campaign->status, [CampaignStatus::VideoGenerationPending, CampaignStatus::VideoGenerating], true)) {
            return;
        }

        if ($scene->image === null || $scene->voiceoverAsset === null) {
            return;
        }

        if ($scene->video !== null) {
            return;
        }

        $model = (string) config('services.kling.model', 'kling-3.0');
        $resolution = (string) config('ai.campaigns.kling_resolution', '1080p');
        $key = hash('sha256', implode('|', [$scene->videoPrompt, $model, $resolution, $scene->duration]));

        $task = $tasks->createOrGet(
            $campaign->uuid,
            $scene->uuid,
            'video',
            'kling',
            'kling:'.$scene->uuid.':'.$key,
            ['prompt' => $scene->videoPrompt, 'model' => $model, 'resolution' => $resolution],
        );

        if ($task->providerTaskId !== null) {
            return;
        }

        $imageUrl = $storage->temporaryUrl($scene->image->path, now()->addHour());

        $submitted = $provider->submit(new SceneVideoRequest(
            campaignUuid: $campaign->uuid,
            sceneUuid: $scene->uuid,
            prompt: $scene->videoPrompt,
            imageUrl: $imageUrl,
            idempotencyKey: $task->idempotencyKey,
            aspectRatio: $campaign->aspectRatio,
            resolution: $resolution,
            durationSeconds: $scene->duration,
        ));

        $tasks->update($task->uuid, [
            'provider_task_id' => $submitted->providerTaskId,
            'status' => $submitted->status,
            'attempts' => $task->attempts + 1,
            'started_at' => now(),
        ]);

        $scenes->updateStatus($scene->uuid, CampaignSceneStatus::VideoGenerating->value);

        if ($campaign->status !== CampaignStatus::VideoGenerating) {
            $workflow->transition($campaign, CampaignStatus::VideoGenerating);
        }

        $audit->log(
            event: 'campaigns.video.submitted',
            subject: $campaign,
            properties: ['scene_uuid' => $scene->uuid, 'provider_task_id' => $submitted->providerTaskId],
            causer: $this->causerId !== null ? User::find($this->causerId) : null,
            logName: 'campaigns',
        );

        PollSceneVideoJob::dispatch($task->uuid);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('campaigns.video.submit_failed', [
            'scene' => $this->sceneUuid,
            'exception' => $exception === null ? null : $exception::class,
        ]);

        app(CampaignSceneRepositoryPort::class)->updateStatus(
            $this->sceneUuid,
            CampaignSceneStatus::Failed->value,
        );

        $campaign = app(CampaignRepositoryPort::class)->findByUuid($this->campaignUuid);

        if ($campaign !== null && $campaign->status->canTransitionTo(CampaignStatus::Failed)) {
            app(CampaignWorkflow::class)->transition($campaign, CampaignStatus::Failed);
        }
    }
}
