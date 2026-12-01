<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Exceptions;

use RuntimeException;

/**
 * A user reached the daily generation ceiling.
 */
final class CampaignQuotaExceededException extends RuntimeException
{
    public static function forStage(string $stage, int $limit): self
    {
        return new self(sprintf(
            'The daily %s limit (%d) has been reached. Try again tomorrow.',
            $stage,
            $limit,
        ));
    }
}
