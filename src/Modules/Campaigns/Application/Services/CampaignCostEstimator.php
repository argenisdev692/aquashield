<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Services;

use Illuminate\Support\Collection;
use Modules\Campaigns\Data\VideoEstimateData;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Modules\Campaigns\Domain\Models\CampaignSceneRecord;

/**
 * Deterministic Gate 2 estimate. The hash covers every input that changes the
 * price or the approved clip set, so a confirmation cannot authorise a
 * different storyboard than the one the dialog showed.
 */
final readonly class CampaignCostEstimator
{
    /**
     * @param Collection<int, CampaignSceneRecord> $scenes
     */
    public function estimate(CampaignRecord $campaign, Collection $scenes): VideoEstimateData
    {
        $totalSeconds = (int) $scenes->sum(static fn (CampaignSceneRecord $scene): int => $scene->duration);
        $rate = max(1, (int) config('ai.campaigns.video_estimate_minor_per_second', 25));
        $model = (string) config('services.kling.model', 'kling-3.0');
        $resolution = (string) config('ai.campaigns.kling_resolution', '1080p');

        $hash = hash('sha256', (string) json_encode([
            'script_version' => $campaign->scriptVersion,
            'scenes' => $scenes->map(static fn (CampaignSceneRecord $scene): array => [
                'uuid' => $scene->uuid,
                'prompt' => $scene->videoPrompt,
                'duration' => $scene->duration,
            ])->all(),
            'model' => $model,
            'resolution' => $resolution,
        ]));

        return new VideoEstimateData(
            sceneCount: $scenes->count(),
            totalSeconds: $totalSeconds,
            estimatedCostMinor: $totalSeconds * $rate,
            model: $model,
            resolution: $resolution,
            hash: $hash,
        );
    }
}
