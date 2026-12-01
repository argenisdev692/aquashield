<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Ports;

/**
 * Progress reporting for a running generation.
 *
 * Application use cases announce stages ("rendering", "cover_image", …) without
 * knowing that the transport is a broadcast event — Infrastructure owns the
 * channel, the null-causer guard and the failure isolation
 * (`SKILL-ARCHITECTURE` §2, invariant 2). Progress is an optional nicety: an
 * implementation must never let a dead broadcaster fail a paid generation.
 */
interface CampaignProgressPort
{
    public function notify(
        ?object $causer,
        string $campaignUuid,
        string $stage,
        string $message,
        int $progress,
        int $iteration = 1,
    ): void;
}
