<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

use Shared\Domain\ValueObjects\ClaimInvoices;

/** The invoices of a claim, seen from another module. */
interface InvoiceDirectory
{
    /**
     * The caller has already checked that the person reaches the claim and may
     * list invoices.
     */
    public function forClaim(int $claimId): ClaimInvoices;
}
