<?php

declare(strict_types=1);

namespace Modules\Invoices\Data;

use Modules\Estimates\Support\Hundredths;
use Modules\Invoices\Models\Invoice;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One invoice with its lines and every figure of its totals. */
#[MapOutputName(SnakeCaseMapper::class)]
final class InvoiceDetailData extends Data
{
    /** @param list<InvoiceItemData> $items */
    public function __construct(
        public InvoiceData $summary,
        public string $billToAddress,
        public ?string $billToPhone,
        public ?string $billToEmail,
        public ?string $claimNumber,
        public ?string $policyNumber,
        public ?string $insuranceCompany,
        public ?string $dateOfLoss,
        public ?string $typeOfLoss,
        public ?string $dateReceived,
        public ?string $dateInspected,
        public ?string $dateEntered,
        public ?string $priceListCode,
        public ?string $notes,
        public string $overheadPercent,
        public string $profitPercent,
        public string $taxPercent,
        public string $subtotal,
        public string $overhead,
        public string $profit,
        public string $tax,
        public ?string $sentAt,
        public ?string $paidAt,
        public array $items,
    ) {}

    /** @param Invoice $invoice with the builder's detail relations */
    public static function fromModel(Invoice $invoice): self
    {
        return new self(
            summary: InvoiceData::fromModel($invoice),
            billToAddress: $invoice->bill_to_address,
            billToPhone: $invoice->bill_to_phone,
            billToEmail: $invoice->bill_to_email,
            claimNumber: $invoice->claim?->claim_internal_id,
            policyNumber: $invoice->policy_number,
            insuranceCompany: $invoice->insurance_company,
            dateOfLoss: $invoice->date_of_loss?->toDateString(),
            typeOfLoss: $invoice->type_of_loss,
            dateReceived: $invoice->date_received?->toDateString(),
            dateInspected: $invoice->date_inspected?->toDateString(),
            dateEntered: $invoice->date_entered?->toDateString(),
            priceListCode: $invoice->price_list_code,
            notes: $invoice->notes,
            overheadPercent: Hundredths::toDecimal($invoice->overhead_bps),
            profitPercent: Hundredths::toDecimal($invoice->profit_bps),
            taxPercent: Hundredths::toDecimal($invoice->tax_bps),
            subtotal: Hundredths::toDecimal($invoice->subtotal_minor),
            overhead: Hundredths::toDecimal($invoice->overhead_minor),
            profit: Hundredths::toDecimal($invoice->profit_minor),
            tax: Hundredths::toDecimal($invoice->tax_minor),
            sentAt: $invoice->sent_at?->toIso8601String(),
            paidAt: $invoice->paid_at?->toIso8601String(),
            items: array_values($invoice->items->map(InvoiceItemData::fromModel(...))->all()),
        );
    }
}
