<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

use Shared\Domain\ValueObjects\ClaimHeading;

/** Claims and who reaches them, seen from another module. */
interface ClaimDirectory
{
    /**
     * A live claim the person reaches. Throws the framework's "not found" for an
     * unknown or deleted claim and "forbidden" for someone else's.
     */
    public function reach(int $actorId, string $claimUuid): ClaimHeading;

    /**
     * The `${name}` values printed on a claim document, also for a deleted claim.
     *
     * @return array<string, string>
     */
    public function documentValues(int $claimId): array;
}
