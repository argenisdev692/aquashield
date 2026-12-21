<?php

declare(strict_types=1);

namespace Modules\Invoices\Actions;

use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Claims\Models\Claim;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Support\InvoiceInput;
use Modules\Invoices\Support\InvoiceSource;
use Modules\Invoices\Support\InvoiceWriter;
use Shared\Domain\Ports\ClaimDirectory;

/**
 * Opens a draft invoice for an approved estimate of a claim. What the request
 * leaves out is taken from the estimate and the claim.
 */
final readonly class CreateInvoiceAction
{
    public function __construct(
        private ClaimDirectory $claims,
        private InvoiceWriter $writer,
    ) {}

    /**
     * @param string|null $idempotencyKey the client's UUID for this one invoice, sent again on a retry
     *
     * @throws ValidationException
     */
    public function execute(User $actor, InvoiceInput $input, string $claimUuid, string $estimateUuid, ?string $idempotencyKey = null): Invoice
    {
        $claimId = $this->claims->reach($actor->id, $claimUuid)->id;

        try {
            return $this->open($actor, $input, $claimId, $estimateUuid, $idempotencyKey);
        } catch (UniqueConstraintViolationException $violation) {
            // Two requests of one person raced on a key that belongs to different claims.
            throw $idempotencyKey === null ? $violation : ValidationException::withMessages([
                'idempotency_key' => 'This key already belongs to another invoice.',
            ]);
        }
    }

    /**
     * @throws ValidationException
     * @throws UniqueConstraintViolationException the key is another claim's, caught by `execute()`
     */
    private function open(User $actor, InvoiceInput $input, int $claimId, string $estimateUuid, ?string $key): Invoice
    {
        return DB::transaction(function () use ($actor, $input, $claimId, $estimateUuid, $key): Invoice {
            // A claim deleted since it was reached has no row to lock: nothing is billed on it.
            $claim = Claim::query()->whereKey($claimId)->lockForUpdate()->first();

            if ($claim === null) {
                throw (new ModelNotFoundException)->setModel(Claim::class);
            }

            // An approved estimate is final, so what is checked here stays true.
            $billable = InvoiceSource::billable($claimId);
            $estimate = $billable->firstWhere('uuid', $estimateUuid);

            if ($estimate === null) {
                throw ValidationException::withMessages([
                    'estimate_uuid' => $billable->isEmpty()
                        ? 'Approve an estimate of this claim before invoicing it.'
                        : 'Only an approved estimate of this claim can be invoiced.',
                ]);
            }

            // The claim row is locked, so a retry that raced the first request waits for it and finds it here.
            $replayed = $this->replayed($actor, $key, $claimId, $estimate->id);

            if ($replayed !== null) {
                return $replayed;
            }

            $invoice = new Invoice;
            $invoice->claim_id = $claimId;
            $invoice->estimate_id = $estimate->id;
            $invoice->idempotency_key = $key;
            $invoice->created_by = $actor->id;
            $invoice->overhead_bps = $estimate->overhead_bps;
            $invoice->profit_bps = $estimate->profit_bps;
            $invoice->tax_bps = $estimate->tax_bps;

            $input = $input->withHeaderDefaults([
                'invoice_date' => now((string) config('claims.timezone'))->toDateString(),
                ...InvoiceSource::billTo($claim),
            ]);

            // Looked up only when the request sent no lines of its own.
            if ($input->lines === null) {
                $input = $input->withLines(InvoiceSource::lines($estimate));
            }

            $this->writer->write($invoice, $claim, $input);

            // Issued from the id: unique without a counter to lock.
            $invoice->invoice_number = 'INV-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT);
            $invoice->save();

            return $invoice;
        }, attempts: 3);
    }

    /**
     * The invoice an earlier request of this person made under the same key, as
     * it stands now (deleted or not), whatever the retry carries. A key used for
     * another claim or estimate is a client mistake, not a retry.
     *
     * @throws ValidationException
     */
    private function replayed(User $actor, ?string $key, int $claimId, int $estimateId): ?Invoice
    {
        if ($key === null) {
            return null;
        }

        $earlier = Invoice::query()->withTrashed()->where('created_by', $actor->id)->where('idempotency_key', $key)->first();

        if ($earlier !== null && ($earlier->claim_id !== $claimId || $earlier->estimate_id !== $estimateId)) {
            throw ValidationException::withMessages(['idempotency_key' => 'This key already belongs to another invoice.']);
        }

        return $earlier;
    }
}
