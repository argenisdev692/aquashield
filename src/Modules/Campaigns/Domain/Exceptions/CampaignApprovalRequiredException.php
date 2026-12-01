<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Exceptions;

use RuntimeException;

final class CampaignApprovalRequiredException extends RuntimeException
{
    public static function forAction(string $action): self
    {
        return new self("Approve the script/storyboard before you {$action}.");
    }
}
