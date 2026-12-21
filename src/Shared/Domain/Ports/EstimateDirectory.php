<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

use Shared\Domain\ValueObjects\ClaimEstimates;

/** The estimates of a claim, seen from another module. */
interface EstimateDirectory
{
    /**
     * The caller has already checked that the person reaches the claim and may
     * list estimates.
     */
    public function forClaim(int $claimId): ClaimEstimates;
}
