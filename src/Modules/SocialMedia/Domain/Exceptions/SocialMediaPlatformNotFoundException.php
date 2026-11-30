<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Domain\Exceptions;

use RuntimeException;

final class SocialMediaPlatformNotFoundException extends RuntimeException
{
    public static function forPlatform(string $platform): self
    {
        return new self("Social media platform [{$platform}] has no stored concept.");
    }
}
