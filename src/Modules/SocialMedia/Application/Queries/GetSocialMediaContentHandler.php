<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Queries;

use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Domain\Entities\SocialMediaContentRecord;
use Modules\SocialMedia\Domain\Exceptions\SocialMediaContentNotFoundException;

final readonly class GetSocialMediaContentHandler
{
    public function __construct(private SocialMediaContentRepositoryPort $content) {}

    public function handle(string $uuid): SocialMediaContentRecord
    {
        return $this->content->findByUuid($uuid)
            ?? throw SocialMediaContentNotFoundException::forUuid($uuid);
    }
}
