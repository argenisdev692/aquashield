<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Services;

use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\InvalidCampaignTransitionException;
use Modules\Campaigns\Domain\Models\CampaignRecord;

/**
 * The only place a campaign status is written. Every caller asks the state
 * machine first, so an invalid move is a 409 instead of a silent data fix.
 */
final readonly class CampaignWorkflow
{
    public function __construct(private CampaignRepositoryPort $campaigns) {}

    public function transition(CampaignRecord $campaign, CampaignStatus $to): CampaignRecord
    {
        if ($campaign->status === $to) {
            return $campaign;
        }

        if (! $campaign->status->canTransitionTo($to)) {
            throw InvalidCampaignTransitionException::between($campaign->status, $to);
        }

        return $this->campaigns->update($campaign->uuid, ['status' => $to->value]);
    }
}
