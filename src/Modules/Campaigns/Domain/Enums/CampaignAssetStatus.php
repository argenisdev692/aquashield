<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Enums;

enum CampaignAssetStatus: string
{
    case Pending = 'pending';
    case Generating = 'generating';
    case Ready = 'ready';
    case Failed = 'failed';
}
