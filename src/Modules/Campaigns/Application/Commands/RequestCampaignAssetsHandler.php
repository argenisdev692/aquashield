<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Domain\Enums\CampaignAssetType;
use Modules\Campaigns\Domain\Models\CampaignRecord;

final readonly class RequestCampaignAssetsHandler
{
    public function __construct(
        private CampaignSceneRepositoryPort $scenes,
        private RequestSceneAssetHandler $request,
    ) {}

    public function handle(CampaignRecord $campaign, object $causer, bool $force = false): int
    {
        $scenes = $this->scenes->forCampaign($campaign->uuid);

        foreach ($scenes as $scene) {
            $this->request->handle($campaign, $scene->uuid, CampaignAssetType::Image, $force, $causer);
            $this->request->handle($campaign, $scene->uuid, CampaignAssetType::Voiceover, $force, $causer);
        }

        return $scenes->count() * 2;
    }
}
