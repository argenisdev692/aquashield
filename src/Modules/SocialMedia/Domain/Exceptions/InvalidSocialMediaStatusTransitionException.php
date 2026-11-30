<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Domain\Exceptions;

use RuntimeException;

final class InvalidSocialMediaStatusTransitionException extends RuntimeException
{
    public static function cannotPublishFrom(string $status): self
    {
        return new self("Publishing from [{$status}] must use the publish action with confirmation.");
    }

    public static function cannotUnpublish(): self
    {
        return new self('A published package cannot be moved to another status by an update.');
    }
}
