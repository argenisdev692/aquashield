<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignSceneRepositoryPort;
use Modules\Campaigns\Domain\Exceptions\CampaignNotEditableException;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Ports\AuditPort;

final readonly class ReorderCampaignScenesHandler
{
    public function __construct(
        private CampaignSceneRepositoryPort $scenes,
        private ReviseScriptHandler $revise,
        private AuditPort $audit,
    ) {}

    /**
     * @param list<string> $uuids
     */
    public function handle(CampaignRecord $campaign, array $uuids): void
    {
        if (! $campaign->status->isEditable()) {
            throw CampaignNotEditableException::forStatus($campaign->status);
        }

        $this->scenes->reorder($campaign->uuid, $uuids);
        $this->scenes->resequence($campaign->uuid);
        $this->revise->handle($campaign);

        $this->audit->log(
            event: 'campaigns.scenes_reordered',
            subject: $campaign,
            properties: ['scene_count' => count($uuids)],
            logName: 'campaigns',
        );
    }
}
