<?php

declare(strict_types=1);

namespace Modules\Invoices\Support;

use Illuminate\Database\Eloquent\Collection;
use Modules\Claims\Models\Claim;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Models\EstimateItem;
use Modules\Estimates\Support\Hundredths;

/**
 * What a new invoice starts from: the approved estimates of a claim and the
 * person to bill. The one place "ready to invoice" is defined.
 */
final class InvoiceSource
{
    /** @return Collection<int, Estimate> the approved estimates of the claim, newest first */
    public static function billable(int $claimId): Collection
    {
        return Estimate::query()
            ->where('claim_id', $claimId)
            ->where('status', EstimateStatus::Approved)
            ->orderByDesc('sequence')
            ->get();
    }

    /** @return array{bill_to_name: string, bill_to_address: string, bill_to_phone: string|null, bill_to_email: string|null} */
    public static function billTo(Claim $claim): array
    {
        $claim->loadMissing(['customer', 'property']);
        $customer = $claim->customer;

        return [
            'bill_to_name' => $customer?->fullName() ?? '',
            'bill_to_address' => $claim->property->addressLine(),
            'bill_to_phone' => $customer->cell_phone ?? $customer?->home_phone,
            'bill_to_email' => $customer?->email,
        ];
    }

    /**
     * The estimate's lines in the shape the invoice takes them.
     *
     * @return list<InvoiceLineInput>
     */
    public static function lines(Estimate $estimate): array
    {
        $estimate->loadMissing('items');

        return array_values($estimate->items->map(static fn (EstimateItem $item): InvoiceLineInput => new InvoiceLineInput(
            serviceDate: null,
            serviceName: $item->name,
            description: $item->description,
            unit: $item->unit,
            quantity: $item->quantity,
            rate: Hundredths::toDecimal($item->unit_price_minor),
            taxable: $item->taxable,
        ))->all());
    }
}
