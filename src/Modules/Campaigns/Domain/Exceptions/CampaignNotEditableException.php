<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Exceptions;

use Modules\Campaigns\Domain\Enums\CampaignStatus;
use RuntimeException;

final class CampaignNotEditableException extends RuntimeException
{
    public static function forStatus(CampaignStatus $status): self
    {
        return new self("A campaign in [{$status->value}] cannot be edited.");
    }
}
