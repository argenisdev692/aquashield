<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Domain\Exceptions;

use RuntimeException;

final class SocialMediaContentNotFoundException extends RuntimeException
{
    public static function forUuid(string $uuid): self
    {
        return new self("Social media content [{$uuid}] was not found.");
    }
}
