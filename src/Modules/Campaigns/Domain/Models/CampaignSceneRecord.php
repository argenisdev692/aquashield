<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Campaigns\Domain\Enums\CampaignSceneStatus;

/**
 * One storyboard row: the explicit timeline the Studio edits and the video
 * jobs consume. Times are whole seconds from the start of the campaign.
 */
final readonly class CampaignSceneRecord
{
    public function __construct(
        public string $uuid,
        public string $campaignUuid,
        public int $sceneNumber,
        public int $startTime,
        public int $endTime,
        public int $duration,
        public string $voiceover,
        public string $visualDescription,
        public string $imagePrompt,
        public string $videoPrompt,
        public ?string $onScreenText,
        public ?string $transition,
        public CampaignSceneStatus $status,
        public ?CampaignAssetRecord $image = null,
        public ?CampaignAssetRecord $voiceoverAsset = null,
        public ?CampaignAssetRecord $video = null,
        public ?CarbonImmutable $createdAt = null,
    ) {}

    public function isReadyForVideo(): bool
    {
        return $this->image !== null && $this->voiceoverAsset !== null;
    }
}
