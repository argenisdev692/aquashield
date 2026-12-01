<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Domain\Exceptions\CampaignNotEditableException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Ports\AuditPort;

final readonly class DeleteCampaignSceneHandler
{
    public function __construct(
        private CampaignSceneRepositoryPort $scenes,
        private ReviseScriptHandler $revise,
        private AuditPort $audit,
    ) {}

    public function handle(CampaignRecord $campaign, string $sceneUuid): void
    {
        if (! $campaign->status->isEditable()) {
            throw CampaignNotEditableException::forStatus($campaign->status);
        }

        if (! $this->scenes->delete($sceneUuid)) {
            return;
        }

        $this->scenes->resequence($campaign->uuid);
        $this->revise->handle($campaign);

        $this->audit->log(
            event: 'campaigns.scene_deleted',
            subject: $campaign,
            properties: ['scene_uuid' => $sceneUuid],
            logName: 'campaigns',
        );
    }
}
