<?php

declare(strict_types=1);

namespace Modules\Invoices\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Models\InvoiceItem;
use Modules\Invoices\Support\InvoiceAccess;
use Shared\Domain\Ports\AuditPort;
use Shared\Support\StaleEditRule;

/**
 * Moves an invoice along its life. Which moves exist is `InvoiceStatus`. Sending
 * records the lines as they went out, because a reopened invoice is rewritten.
 */
final readonly class ChangeInvoiceStatusAction
{
    public function __construct(
        private InvoiceAccess $access,
        private AuditPort $audit,
    ) {}

    /**
     * @param string|null $seenAt the `updated_at` the person reviewed
     *
     * @throws ValidationException
     */
    public function execute(User $actor, string $uuid, InvoiceStatus $next, ?string $seenAt = null): Invoice
    {
        $id = $this->access->find($actor, $uuid)->id;

        return DB::transaction(function () use ($actor, $id, $next, $seenAt): Invoice {
            $invoice = Invoice::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (! $invoice->status->canBecome($next)) {
                throw ValidationException::withMessages([
                    'status' => "A {$invoice->status->value} invoice cannot become {$next->value}.",
                ]);
            }

            // Final moves land only on the version the person reviewed.
            if ($seenAt === null && ($next === InvoiceStatus::Paid || $next === InvoiceStatus::Cancelled)) {
                throw ValidationException::withMessages([
                    'updated_at' => 'Send the updated_at you reviewed to mark it paid or cancel it.',
                ]);
            }

            StaleEditRule::assertUnchanged($invoice->updated_at, $seenAt);

            $sentLines = [];

            if ($next === InvoiceStatus::Sent) {
                $sentLines = $invoice->items()
                    ->get(['service_name', 'unit', 'quantity', 'rate_minor', 'amount_minor', 'taxable'])
                    ->map(static fn (InvoiceItem $line): array => [
                        'service_name' => $line->service_name,
                        'unit' => $line->unit,
                        'quantity' => $line->quantity,
                        'rate_minor' => $line->rate_minor,
                        'amount_minor' => $line->amount_minor,
                        'taxable' => $line->taxable,
                    ])
                    ->all();

                if ($sentLines === []) {
                    throw ValidationException::withMessages(['status' => 'Add at least one line first.']);
                }
            }

            $now = now()->toImmutable();
            $invoice->status = $next;
            $invoice->sent_at = match ($next) {
                InvoiceStatus::Draft => null,
                InvoiceStatus::Sent => $now,
                default => $invoice->sent_at,
            };

            if ($next === InvoiceStatus::Paid) {
                $invoice->paid_at = $now;
                $invoice->amount_paid_minor = $invoice->total_minor;
                $invoice->balance_due_minor = 0;
            }

            // Nothing is owed on a cancelled invoice; what was paid stays on record.
            if ($next === InvoiceStatus::Cancelled) {
                $invoice->balance_due_minor = 0;
            }

            $invoice->save();

            if ($next === InvoiceStatus::Sent) {
                // Names, quantities and money only: the descriptions are free text, as in the model log.
                $this->audit->log('invoice.sent', $invoice, [
                    'lines' => $sentLines,
                    'subtotal_minor' => $invoice->subtotal_minor,
                    'total_minor' => $invoice->total_minor,
                ], $actor, 'invoice');
            }

            return $invoice;
        }, attempts: 3);
    }
}
