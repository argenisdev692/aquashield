<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Models;

final readonly class CampaignAssemblyRequest
{
    /**
     * @param list<SceneAssemblyInput> $scenes
     */
    public function __construct(
        public string $campaignUuid,
        public string $aspectRatio,
        public array $scenes,
        public string $outputPrefix,
    ) {}
}
