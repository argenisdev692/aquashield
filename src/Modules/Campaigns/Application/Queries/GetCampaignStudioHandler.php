<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Queries;

use Illuminate\Support\Collection;
use Modules\Campaigns\Application\Ports\CampaignAssetRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Application\Ports\CampaignTaskRepositoryPort;
use Modules\Campaigns\Application\Services\CampaignCostEstimator;
use Modules\Campaigns\Data\VideoEstimateData;
use Modules\Campaigns\Domain\Exceptions\CampaignNotFoundException;
use Modules\Campaigns\Domain\Models\CampaignAssetRecord;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Modules\Campaigns\Domain\Models\CampaignSceneRecord;
use Modules\Campaigns\Domain\Models\CampaignTaskRecord;

final readonly class GetCampaignStudioHandler
{
    public function __construct(
        private CampaignRepositoryPort $campaigns,
        private CampaignSceneRepositoryPort $scenes,
        private CampaignAssetRepositoryPort $assets,
        private CampaignTaskRepositoryPort $tasks,
        private CampaignCostEstimator $estimator,
    ) {}

    /**
     * @return array{
     *     campaign: CampaignRecord,
     *     scenes: Collection<int, CampaignSceneRecord>,
     *     assets: Collection<int, CampaignAssetRecord>,
     *     tasks: Collection<int, CampaignTaskRecord>,
     *     estimate: VideoEstimateData
     * }
     */
    public function handle(string $uuid): array
    {
        $campaign = $this->campaigns->findByUuid($uuid)
            ?? throw CampaignNotFoundException::forUuid($uuid);

        $scenes = $this->scenes->forCampaign($campaign->uuid);

        return [
            'campaign' => $campaign,
            'scenes' => $scenes,
            'assets' => $this->assets->forCampaign($campaign->uuid),
            'tasks' => $this->tasks->forCampaign($campaign->uuid),
            'estimate' => $this->estimator->estimate($campaign, $scenes),
        ];
    }
}
