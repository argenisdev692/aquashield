<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Data\CampaignSceneData;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Exceptions\CampaignNotEditableException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Modules\Campaigns\Domain\Models\CampaignSceneRecord;
use Shared\Domain\Ports\AuditPort;

final readonly class UpdateCampaignSceneHandler
{
    public function __construct(
        private CampaignSceneRepositoryPort $scenes,
        private CampaignAssetRepositoryPort $assets,
        private ReviseScriptHandler $revise,
        private AuditPort $audit,
    ) {}

    public function handle(CampaignRecord $campaign, CampaignSceneRecord $scene, CampaignSceneData $data): CampaignSceneRecord
    {
        if (! $campaign->status->isEditable()) {
            throw CampaignNotEditableException::forStatus($campaign->status);
        }

        if ($data->voiceover !== $scene->voiceover) {
            $this->deleteAsset($scene->uuid, CampaignAssetType::Voiceover);
        }

        if ($data->imagePrompt !== $scene->imagePrompt) {
            $this->deleteAsset($scene->uuid, CampaignAssetType::Image);
        }

        if ($data->videoPrompt !== $scene->videoPrompt) {
            $this->deleteAsset($scene->uuid, CampaignAssetType::Video);
        }

        $this->scenes->update($scene->uuid, $data->toAttributes());
        $this->scenes->resequence($campaign->uuid);
        $this->revise->handle($campaign);

        $this->audit->log(
            event: 'campaigns.scene_updated',
            subject: $campaign,
            properties: ['scene_uuid' => $scene->uuid],
            logName: 'campaigns',
        );

        return $this->scenes->findByUuid($scene->uuid) ?? $scene;
    }

    private function deleteAsset(string $sceneUuid, CampaignAssetType $type): void
    {
        $this->assets->deleteForSceneType($sceneUuid, $type);
    }
}
