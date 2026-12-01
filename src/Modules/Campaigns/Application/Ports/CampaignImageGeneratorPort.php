<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

interface CampaignImageGeneratorPort
{
    /**
     * @return array{path: string, mime: string, bytes: int, width: int|null, height: int|null, provider: string, model: string|null}
     */
    public function generate(string $prompt, string $aspectRatio, string $pathPrefix): array;
}
