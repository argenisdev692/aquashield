<?php

declare(strict_types=1);

namespace Modules\Invoices\Adapters;

use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Models\Invoice;
use Shared\Domain\Ports\InvoiceDirectory;
use Shared\Domain\ValueObjects\ClaimInvoices;

/** `InvoiceDirectory` for the claim screen. */
final readonly class InvoiceDirectoryAdapter implements InvoiceDirectory
{
    public function forClaim(int $claimId): ClaimInvoices
    {
        $rows = Invoice::query()
            ->where('claim_id', $claimId)
            ->orderByDesc('id')
            ->get(['uuid', 'status']);

        return new ClaimInvoices(
            count: $rows->count(),
            latestUuid: $rows->first()?->uuid,
            issued: $rows->contains(static fn (Invoice $row): bool => $row->status === InvoiceStatus::Sent || $row->status === InvoiceStatus::Paid),
        );
    }
}
