<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

/**
 * Per-user, per-day ceilings for the two expensive stages.
 *
 * Route throttles bound burst rate; this port bounds daily spend. Both stages
 * are counted separately because a script run is cheap relative to a video
 * clip, and a user may legitimately regenerate one scene image many times.
 */
interface CampaignQuotaPort
{
    public function assertCanGenerateScript(object $causer): void;

    public function assertCanGenerateAssets(object $causer, int $count = 1): void;
}
