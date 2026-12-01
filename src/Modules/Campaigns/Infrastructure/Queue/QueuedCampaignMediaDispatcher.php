<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Queue;

use Modules\Campaigns\Application\Ports\CampaignMediaDispatcherPort;

/**
 * @see CampaignMediaDispatcherPort
 */
final readonly class QueuedCampaignMediaDispatcher implements CampaignMediaDispatcherPort
{
    public function image(string $campaignUuid, string $sceneUuid, bool $force, ?int $causerId): void
    {
        GenerateSceneImageJob::dispatch($campaignUuid, $sceneUuid, $force, $causerId);
    }

    public function voiceover(string $campaignUuid, string $sceneUuid, bool $force, ?int $causerId): void
    {
        GenerateSceneVoiceoverJob::dispatch($campaignUuid, $sceneUuid, $force, $causerId);
    }

    public function video(string $campaignUuid, string $sceneUuid, ?int $causerId): void
    {
        SubmitSceneVideoJob::dispatch($campaignUuid, $sceneUuid, $causerId);
    }

    public function assemble(string $campaignUuid, ?int $causerId): void
    {
        AssembleCampaignVideoJob::dispatch($campaignUuid, $causerId);
    }
}
