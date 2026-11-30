<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Queries;

use Modules\SocialMedia\Application\DTOs\SocialMediaContentData;
use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Domain\Exceptions\SocialMediaContentNotFoundException;

final readonly class GetSocialMediaContentDetailHandler
{
    public function __construct(private SocialMediaContentRepositoryPort $content) {}

    public function handle(string $uuid): SocialMediaContentData
    {
        $record = $this->content->findByUuid($uuid)
            ?? throw SocialMediaContentNotFoundException::forUuid($uuid);

        return SocialMediaContentData::fromRecord($record);
    }
}
