<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Enums;

enum CampaignAssetType: string
{
    case Image = 'image';
    case Voiceover = 'voiceover';
    case Video = 'video';
    case Thumbnail = 'thumbnail';
    case FinalVideo = 'final_video';
    case Subtitles = 'subtitles';
}
