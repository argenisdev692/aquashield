<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Enums;

enum CampaignSceneStatus: string
{
    case Pending = 'pending';
    case ImageReady = 'image_ready';
    case VoiceoverReady = 'voiceover_ready';
    case VideoGenerating = 'video_generating';
    case VideoReady = 'video_ready';
    case Failed = 'failed';
}
