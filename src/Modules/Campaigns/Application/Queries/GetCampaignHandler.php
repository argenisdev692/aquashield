<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Queries;

use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Domain\Exceptions\CampaignNotFoundException;
use Modules\Campaigns\Domain\Models\CampaignRecord;

final readonly class GetCampaignHandler
{
    public function __construct(private CampaignRepositoryPort $campaigns) {}

    public function handle(string $uuid): CampaignRecord
    {
        return $this->campaigns->findByUuid($uuid)
            ?? throw CampaignNotFoundException::forUuid($uuid);
    }
}
