<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignTaskRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignCostEstimator;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\CampaignNotEditableException;
use Modules\Campaigns\Domain\Exceptions\CampaignSceneNotFoundException;
use Modules\Campaigns\Domain\Models\CampaignRecord;

/**
 * Regenerates one scene clip without rebuilding the rest: the old video asset
 * and its Kling task are removed, then Gate 2 is re-confirmed for the exact
 * current scene set and only the missing scene is submitted.
 */
final readonly class RegenerateSceneVideoHandler
{
    public function __construct(
        private CampaignRepositoryPort $campaigns,
        private CampaignSceneRepositoryPort $scenes,
        private CampaignAssetRepositoryPort $assets,
        private CampaignTaskRepositoryPort $tasks,
        private CampaignCostEstimator $estimator,
        private ConfirmVideoGenerationHandler $confirm,
    ) {}

    public function handle(CampaignRecord $campaign, string $sceneUuid, object $causer): void
    {
        if (! in_array($campaign->status, [CampaignStatus::Completed, CampaignStatus::AssetsReview], true)) {
            throw CampaignNotEditableException::forStatus($campaign->status);
        }

        $scene = $this->scenes->findByUuid($sceneUuid);

        if ($scene === null || $scene->campaignUuid !== $campaign->uuid || $scene->video === null) {
            throw CampaignSceneNotFoundException::forUuid($sceneUuid);
        }

        $this->assets->delete($scene->video->uuid);
        $this->tasks->deleteForSceneType($scene->uuid, 'video');

        $fresh = $this->campaigns->findByUuid($campaign->uuid);

        if ($fresh === null) {
            throw CampaignSceneNotFoundException::forUuid($sceneUuid);
        }

        $estimate = $this->estimator->estimate($fresh, $this->scenes->forCampaign($fresh->uuid));

        $this->confirm->handle($fresh, $estimate->hash, $causer);
    }
}
