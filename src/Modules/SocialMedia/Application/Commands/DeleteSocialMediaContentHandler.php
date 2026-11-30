<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Commands;

use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Domain\Exceptions\SocialMediaContentNotFoundException;

/**
 * Soft-deletes a single content package by UUID. Generated assets (images,
 * voiceover) are intentionally kept on R2 so a restore is lossless.
 * Authorization (permission:DELETE_SOCIAL_MEDIA) is enforced at the route.
 */
final readonly class DeleteSocialMediaContentHandler
{
    public function __construct(private SocialMediaContentRepositoryPort $content) {}

    public function handle(string $uuid): bool
    {
        if (! $this->content->softDelete($uuid)) {
            throw SocialMediaContentNotFoundException::forUuid($uuid);
        }

        return true;
    }
}
