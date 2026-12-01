<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Exceptions;

use RuntimeException;

/**
 * A campaign UUID that does not resolve to a row.
 *
 * Domain-owned so Application can fail with business intent without importing
 * the ORM's `ModelNotFoundException` (`SKILL-ARCHITECTURE` §2, invariant 2).
 * `bootstrap/app.php` renders it as a 404 on both surfaces.
 */
final class CampaignNotFoundException extends RuntimeException
{
    public static function forUuid(string $uuid): self
    {
        return new self("Campaign [{$uuid}] was not found.");
    }
}
