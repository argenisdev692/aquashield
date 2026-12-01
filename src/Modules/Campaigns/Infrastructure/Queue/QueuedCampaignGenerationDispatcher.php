<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Queue;

use Modules\Campaigns\Application\Ports\CampaignGenerationDispatcherPort;
use Modules\Campaigns\Data\GenerateCampaignData;

/**
 * @see CampaignGenerationDispatcherPort
 */
final readonly class QueuedCampaignGenerationDispatcher implements CampaignGenerationDispatcherPort
{
    public function dispatch(string $campaignUuid, GenerateCampaignData $data, ?int $causerId = null): void
    {
        GenerateCampaignJob::dispatch($campaignUuid, $data, $causerId);
    }
}
