<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Exceptions;

use Modules\Campaigns\Domain\Enums\CampaignStatus;
use RuntimeException;

/**
 * An attempted workflow move that the state machine forbids.
 */
final class InvalidCampaignTransitionException extends RuntimeException
{
    public static function between(CampaignStatus $from, CampaignStatus $to): self
    {
        return new self(sprintf(
            'A campaign cannot move from [%s] to [%s].',
            $from->value,
            $to->value,
        ));
    }
}
