<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

use Modules\Campaigns\Domain\Models\CampaignAssemblyRequest;

interface VideoAssemblerPort
{
    /**
     * @return array{path: string, mime: string, bytes: int, duration_ms: int|null, thumbnail_path: string, subtitle_path: string}
     */
    public function assemble(CampaignAssemblyRequest $request): array;
}
