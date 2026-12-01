<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Exceptions;

use RuntimeException;

final class CampaignConflictException extends RuntimeException
{
    public static function forUuid(string $uuid): self
    {
        return new self("Campaign [{$uuid}] changed while you were editing it. Reload and try again.");
    }
}
