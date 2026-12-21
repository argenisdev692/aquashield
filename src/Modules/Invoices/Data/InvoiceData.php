<?php

declare(strict_types=1);

namespace Modules\Invoices\Data;

use Modules\Estimates\Support\Hundredths;
use Modules\Invoices\Models\Invoice;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One row of the list. Money is a two-decimal string. */
#[MapOutputName(SnakeCaseMapper::class)]
final class InvoiceData extends Data
{
    public function __construct(
        public string $uuid,
        public string $number,
        public string $status,
        public string $claimUuid,
        public string $claimReference,
        public string $billToName,
        public string $propertyAddress,
        public string $estimateUuid,
        public string $estimateNumber,
        public string $invoiceDate,
        public string $total,
        public string $amountPaid,
        public string $balanceDue,
        public string $createdBy,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    /** @param Invoice $invoice with the builder's list relations */
    public static function fromModel(Invoice $invoice): self
    {
        $claim = $invoice->claim;
        abort_if($claim === null, 404);

        return new self(
            uuid: $invoice->uuid,
            number: (string) $invoice->invoice_number,
            status: $invoice->status->value,
            claimUuid: $claim->uuid,
            claimReference: $claim->claim_internal_id,
            billToName: $invoice->bill_to_name,
            propertyAddress: $claim->property->addressLine(),
            estimateUuid: $invoice->estimate->uuid,
            estimateNumber: $claim->claim_internal_id.'-E'.$invoice->estimate->sequence,
            invoiceDate: $invoice->invoice_date->toDateString(),
            total: Hundredths::toDecimal($invoice->total_minor),
            amountPaid: Hundredths::toDecimal($invoice->amount_paid_minor),
            balanceDue: Hundredths::toDecimal($invoice->balance_due_minor),
            createdBy: trim($invoice->creator->first_name.' '.$invoice->creator->last_name),
            createdAt: $invoice->created_at?->toIso8601String(),
            updatedAt: $invoice->updated_at?->toIso8601String(),
            deletedAt: $invoice->deleted_at?->toIso8601String(),
        );
    }
}
