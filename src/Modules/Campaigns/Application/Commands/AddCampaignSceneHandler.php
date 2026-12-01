<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Data\CampaignSceneData;
use Modules\Campaigns\Domain\Exceptions\CampaignNotEditableException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Modules\Campaigns\Domain\Models\CampaignSceneRecord;
use Shared\Domain\Ports\AuditPort;

final readonly class AddCampaignSceneHandler
{
    public function __construct(
        private CampaignSceneRepositoryPort $scenes,
        private ReviseScriptHandler $revise,
        private AuditPort $audit,
    ) {}

    public function handle(CampaignRecord $campaign, CampaignSceneData $data): CampaignSceneRecord
    {
        if (! $campaign->status->isEditable()) {
            throw CampaignNotEditableException::forStatus($campaign->status);
        }

        $scene = $this->scenes->create($campaign->uuid, [
            ...$data->toAttributes(),
            'start_time' => 0,
            'end_time' => $data->duration,
        ]);

        $this->scenes->resequence($campaign->uuid);
        $this->revise->handle($campaign);

        $this->audit->log(
            event: 'campaigns.scene_added',
            subject: $campaign,
            properties: ['scene_uuid' => $scene->uuid, 'duration' => $data->duration],
            logName: 'campaigns',
        );

        return $this->scenes->findByUuid($scene->uuid) ?? $scene;
    }
}
