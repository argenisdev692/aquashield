<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Queue;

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
use Illuminate\Support\Str;
use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignTaskRepositoryPort;
use Modules\Campaigns\Application\Ports\VideoGenerationPort;
use Modules\Campaigns\Application\Services\CampaignWorkflow;
use Modules\Campaigns\Domain\Enums\CampaignAssetStatus;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Enums\CampaignSceneStatus;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Shared\Domain\Ports\AuditPort;
use Throwable;

#[Queue('ai')]
#[Tries(240)]
#[Backoff([15])]
#[Timeout(60)]
final class PollSceneVideoJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $uniqueFor = 90;

    public function __construct(private readonly string $taskUuid) {}

    public function uniqueId(): string
    {
        return 'campaign-video-poll:'.$this->taskUuid;
    }

    public function handle(
        CampaignTaskRepositoryPort $tasks,
        CampaignRepositoryPort $campaigns,
        CampaignSceneRepositoryPort $scenes,
        CampaignAssetRepositoryPort $assets,
        VideoGenerationPort $provider,
        CampaignWorkflow $workflow,
        AuditPort $audit,
    ): void {
        $task = $tasks->findByUuid($this->taskUuid);

        if ($task === null || $task->providerTaskId === null || in_array($task->status, ['succeeded', 'failed'], true)) {
            return;
        }

        $campaign = $campaigns->findByUuid($task->campaignUuid);
        $scene = $task->sceneUuid !== null ? $scenes->findByUuid($task->sceneUuid) : null;

        if ($campaign === null || $scene === null) {
            return;
        }

        $status = $provider->status($task->providerTaskId);

        $tasks->update($task->uuid, [
            'status' => $status->status === 'succeeded' ? 'processing' : $status->status,
            'progress' => $status->progress,
            'attempts' => $task->attempts + 1,
            'error_message' => $status->error,
        ]);

        if (in_array($status->status, ['pending', 'processing'], true)) {
            $this->release(15);

            return;
        }

        if ($status->status === 'failed' || $status->outputUrl === null) {
            $scenes->updateStatus($scene->uuid, CampaignSceneStatus::Failed->value);

            if ($campaign->status->canTransitionTo(CampaignStatus::Failed)) {
                $workflow->transition($campaign, CampaignStatus::Failed);
            }

            return;
        }

        $download = $provider->download(
            $status->outputUrl,
            'campaigns/'.$campaign->uuid.'/scenes/'.$scene->uuid.'/video-'.(string) Str::uuid7().'.mp4',
        );

        $assets->createForScene($campaign->uuid, $scene->uuid, [
            'type' => CampaignAssetType::Video->value,
            'status' => CampaignAssetStatus::Ready->value,
            'disk' => 'r2',
            'path' => $download['path'],
            'mime' => $download['mime'],
            'bytes' => $download['bytes'],
            'provider' => 'kling',
            'model' => (string) config('services.kling.model', 'kling-3.0'),
            'prompt' => $scene->videoPrompt,
            'meta' => ['provider_task_id' => $task->providerTaskId],
        ]);

        $scenes->updateStatus($scene->uuid, CampaignSceneStatus::VideoReady->value);
        $tasks->update($task->uuid, ['status' => 'succeeded', 'progress' => 100, 'finished_at' => now()]);

        if ($scenes->allHaveVideo($campaign->uuid)) {
            $fresh = $campaigns->findByUuid($campaign->uuid);

            if ($fresh !== null && $fresh->status->canTransitionTo(CampaignStatus::AssemblyPending)) {
                $workflow->transition($fresh, CampaignStatus::AssemblyPending);
            }
        }

        $audit->log(
            event: 'campaigns.video.completed',
            subject: $campaign,
            properties: ['scene_uuid' => $scene->uuid, 'provider_task_id' => $task->providerTaskId],
            logName: 'campaigns',
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('campaigns.video.poll_failed', [
            'task' => $this->taskUuid,
            'exception' => $exception === null ? null : $exception::class,
        ]);

        $tasks = app(CampaignTaskRepositoryPort::class);
        $tasks->update($this->taskUuid, [
            'status' => 'failed',
            'error_message' => 'The provider task could not be completed.',
        ]);

        $task = $tasks->findByUuid($this->taskUuid);

        if ($task === null || $task->sceneUuid === null) {
            return;
        }

        app(CampaignSceneRepositoryPort::class)->updateStatus(
            $task->sceneUuid,
            CampaignSceneStatus::Failed->value,
        );

        $campaign = app(CampaignRepositoryPort::class)->findByUuid($task->campaignUuid);

        if ($campaign !== null && $campaign->status->canTransitionTo(CampaignStatus::Failed)) {
            app(CampaignWorkflow::class)->transition($campaign, CampaignStatus::Failed);
        }
    }
}
