<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Commands;

use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Domain\Exceptions\SocialMediaContentNotFoundException;

/**
 * Restores a single suspended content package by UUID.
 * Authorization (permission:RESTORE_SOCIAL_MEDIA) is enforced at the route.
 */
final readonly class RestoreSocialMediaContentHandler
{
    public function __construct(private SocialMediaContentRepositoryPort $content) {}

    public function handle(string $uuid): bool
    {
        if (! $this->content->restore($uuid)) {
            throw SocialMediaContentNotFoundException::forUuid($uuid);
        }

        return true;
    }
}
