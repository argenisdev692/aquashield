<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Exceptions;

use RuntimeException;

final class CampaignSceneNotFoundException extends RuntimeException
{
    public static function forUuid(string $uuid): self
    {
        return new self("Campaign scene [{$uuid}] was not found.");
    }
}
