<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Commands;

use Modules\SocialMedia\Application\DTOs\ImageConceptData;
use Modules\SocialMedia\Application\Ports\SocialMediaAssetRendererPort;
use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Domain\Entities\SocialMediaContentRecord;
use Modules\SocialMedia\Domain\Enums\SocialMediaImageMode;
use Modules\SocialMedia\Domain\Exceptions\SocialMediaPlatformNotFoundException;
use Shared\Domain\Ports\AuditPort;

final readonly class RegenerateSocialMediaPlatformImageHandler
{
    public function __construct(
        private SocialMediaContentRepositoryPort $content,
        private SocialMediaAssetRendererPort $renderer,
        private AuditPort $audit,
    ) {}

    public function handle(
        SocialMediaContentRecord $content,
        string $platform,
        SocialMediaImageMode $mode,
        ?object $causer = null,
    ): SocialMediaContentRecord {
        $platforms = $content->getPlatforms() ?? [];
        $variation = $platforms[$platform] ?? null;

        if (! is_array($variation)) {
            throw SocialMediaPlatformNotFoundException::forPlatform($platform);
        }

        $concept = $variation['image_concept'] ?? null;

        if (! is_array($concept)) {
            throw SocialMediaPlatformNotFoundException::forPlatform($platform);
        }

        $image = $this->renderer->regeneratePlatformImage(
            $platform,
            ImageConceptData::fromResponse($concept),
            $mode,
        );

        $variation['image_path'] = $image->path;
        $variation['image_url'] = $image->url;
        $variation['image_prompt'] = $image->prompt;
        $platforms[$platform] = $variation;

        $updated = $this->content->update($content->getUuid(), ['platforms' => $platforms]);

        $this->audit->log(
            event: 'social_media.platform_image_regenerated',
            subject: $updated,
            properties: ['platform' => $platform, 'image_mode' => $mode->value],
            causer: $causer,
            logName: 'social_media',
        );

        return $updated;
    }
}
