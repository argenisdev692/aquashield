<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

/**
 * Queue boundary for the paid media stages. Application handlers enqueue work
 * through this port; the Infrastructure adapter owns the concrete job classes.
 */
interface CampaignMediaDispatcherPort
{
    public function image(string $campaignUuid, string $sceneUuid, bool $force, ?int $causerId): void;

    public function voiceover(string $campaignUuid, string $sceneUuid, bool $force, ?int $causerId): void;

    public function video(string $campaignUuid, string $sceneUuid, ?int $causerId): void;

    public function assemble(string $campaignUuid, ?int $causerId): void;
}
