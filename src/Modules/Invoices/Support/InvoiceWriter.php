<?php

declare(strict_types=1);

namespace Modules\Invoices\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Claims\Models\Claim;
use Modules\Estimates\Support\EstimateTotals;
use Modules\Estimates\Support\Hundredths;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Models\InvoiceItem;
use Shared\Domain\Ports\AuditPort;

/**
 * The one writer of an invoice's header, lines and totals, for create and
 * update. The caller holds the transaction and the row lock.
 *
 * Totals follow the estimate's own rules (`EstimateTotals`), so an invoice of
 * an unchanged estimate matches its replacement cost to the cent. Depreciation
 * and the deductible are not taken off: the invoice bills the work.
 */
final readonly class InvoiceWriter
{
    /** Largest line, in cents: it keeps every sum and rate inside 64 bits. */
    private const int MAX_LINE = 9_999_999_999;

    public function __construct(private AuditPort $audit) {}

    /**
     * A header field that is absent keeps its value; the lines are always replaced.
     *
     * @throws ValidationException
     */
    public function write(Invoice $invoice, Claim $claim, InvoiceInput $input): void
    {
        foreach ($input->header as $field => $value) {
            $invoice->setAttribute($field, $value);
        }

        if (blank($invoice->getAttributes()['bill_to_name'] ?? null)) {
            throw ValidationException::withMessages(['bill_to_name' => 'Enter who is billed.']);
        }

        $this->snapshotClaim($invoice, $claim);

        if ($input->overheadPercent !== null) {
            $invoice->overhead_bps = Hundredths::fromInput($input->overheadPercent);
        }

        if ($input->profitPercent !== null) {
            $invoice->profit_bps = Hundredths::fromInput($input->profitPercent);
        }

        if ($input->taxPercent !== null) {
            $invoice->tax_bps = Hundredths::fromInput($input->taxPercent);
        }

        if ($input->amountPaid !== null) {
            $invoice->amount_paid_minor = Hundredths::fromInput($input->amountPaid);
        }

        $lines = $this->lines($input->lines ?? []);
        $totals = EstimateTotals::of(
            array_map(static fn (array $line): array => [...$line, 'depreciation_minor' => 0], $lines),
            $invoice->overhead_bps,
            $invoice->profit_bps,
            $invoice->tax_bps,
        );

        if ($invoice->amount_paid_minor > $totals->total) {
            throw ValidationException::withMessages(['amount_paid' => 'The amount paid cannot exceed the total.']);
        }

        $invoice->subtotal_minor = $totals->subtotal;
        $invoice->overhead_minor = $totals->overhead;
        $invoice->profit_minor = $totals->profit;
        $invoice->tax_minor = $totals->tax;
        $invoice->total_minor = $totals->total;
        $invoice->balance_due_minor = $totals->total - $invoice->amount_paid_minor;
        // Lines alone leave the row unchanged; the stale-edit check reads this.
        $invoice->updated_at = now()->toImmutable();
        $invoice->save();

        $invoice->items()->delete();
        $now = now();

        if ($lines !== []) {
            InvoiceItem::query()->insert(array_map(static fn (array $line): array => [
                ...$line,
                'uuid' => (string) Str::uuid7(),
                'invoice_id' => $invoice->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], $lines));
        }

        // The model log misses a change that leaves every total as it was.
        $this->audit->log('invoice.lines_saved', $invoice, ['lines' => count($lines)], null, 'invoice');
    }

    private function snapshotClaim(Invoice $invoice, Claim $claim): void
    {
        $claim->loadMissing(['insuranceCompany', 'typeDamage']);

        $invoice->claim_number = $claim->claim_number;
        $invoice->policy_number = $claim->policy_number;
        $invoice->insurance_company = $claim->insuranceCompany?->insurance_company_name;
        $invoice->date_of_loss = $claim->date_of_loss;
        $invoice->type_of_loss = $claim->typeDamage->type_damage_name;
    }

    /**
     * @param list<InvoiceLineInput> $items
     * @return list<array{sort_order: int, service_date: string|null, service_name: string, description: string|null, unit: string, quantity: string, rate_minor: int, amount_minor: int, taxable: bool}>
     *
     * @throws ValidationException
     */
    private function lines(array $items): array
    {
        $lines = [];

        foreach ($items as $index => $item) {
            $quantity = Hundredths::fromInput($item->quantity);
            $rate = Hundredths::fromInput($item->rate);
            $amount = EstimateTotals::lineAmount($quantity, $rate);

            if ($amount > self::MAX_LINE) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => 'This line is over 99,999,999.99.']);
            }

            $lines[] = [
                'sort_order' => $index + 1,
                'service_date' => $item->serviceDate,
                'service_name' => $item->serviceName,
                'description' => $item->description,
                'unit' => $item->unit,
                'quantity' => Hundredths::toDecimal($quantity),
                'rate_minor' => $rate,
                'amount_minor' => $amount,
                'taxable' => $item->taxable,
            ];
        }

        return $lines;
    }
}
