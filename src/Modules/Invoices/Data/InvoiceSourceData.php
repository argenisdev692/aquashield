<?php

declare(strict_types=1);

namespace Modules\Invoices\Data;

use Modules\Claims\Models\Claim;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Support\Hundredths;
use Modules\Invoices\Support\InvoiceLineInput;
use Modules\Invoices\Support\InvoiceSource;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** What the new invoice form starts filled with, for one claim and estimate. */
#[MapOutputName(SnakeCaseMapper::class)]
final class InvoiceSourceData extends Data
{
    /**
     * @param list<InvoiceEstimateOptionData> $estimates
     * @param list<InvoiceSourceLineData> $items
     */
    public function __construct(
        public string $claimUuid,
        public string $claimReference,
        public string $estimateUuid,
        public array $estimates,
        public string $billToName,
        public string $billToAddress,
        public ?string $billToPhone,
        public ?string $billToEmail,
        public string $overheadPercent,
        public string $profitPercent,
        public string $taxPercent,
        public array $items,
    ) {}

    /**
     * @param Claim $claim with `customer` and `property`
     * @param non-empty-list<Estimate> $billable the claim's approved estimates
     * @param Estimate $chosen one of them, with `items`
     */
    public static function build(Claim $claim, array $billable, Estimate $chosen): self
    {
        $billTo = InvoiceSource::billTo($claim);

        return new self(
            claimUuid: $claim->uuid,
            claimReference: $claim->claim_internal_id,
            estimateUuid: $chosen->uuid,
            estimates: array_map(static fn (Estimate $estimate): InvoiceEstimateOptionData => new InvoiceEstimateOptionData(
                uuid: $estimate->uuid,
                number: $claim->claim_internal_id.'-E'.$estimate->sequence,
                type: $estimate->type->value,
                total: Hundredths::toDecimal($estimate->total_minor),
            ), $billable),
            billToName: $billTo['bill_to_name'],
            billToAddress: $billTo['bill_to_address'],
            billToPhone: $billTo['bill_to_phone'],
            billToEmail: $billTo['bill_to_email'],
            overheadPercent: Hundredths::toDecimal($chosen->overhead_bps),
            profitPercent: Hundredths::toDecimal($chosen->profit_bps),
            taxPercent: Hundredths::toDecimal($chosen->tax_bps),
            items: array_map(
                static fn (InvoiceLineInput $line): InvoiceSourceLineData => new InvoiceSourceLineData(
                    serviceName: $line->serviceName,
                    description: $line->description,
                    unit: $line->unit,
                    quantity: $line->quantity,
                    rate: $line->rate,
                    taxable: $line->taxable,
                ),
                InvoiceSource::lines($chosen),
            ),
        );
    }
}
