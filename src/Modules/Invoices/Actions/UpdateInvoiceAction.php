<?php

declare(strict_types=1);

namespace Modules\Invoices\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Claims\Models\Claim;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Support\InvoiceAccess;
use Modules\Invoices\Support\InvoiceInput;
use Modules\Invoices\Support\InvoiceWriter;
use Shared\Support\StaleEditRule;

/** Saves a draft. Anything already sent, paid or cancelled stays as it was. */
final readonly class UpdateInvoiceAction
{
    public function __construct(
        private InvoiceAccess $access,
        private InvoiceWriter $writer,
    ) {}

    /**
     * @param string|null $seenAt the `updated_at` the person reviewed
     *
     * @throws ValidationException
     */
    public function execute(User $actor, string $uuid, InvoiceInput $input, ?string $seenAt = null): Invoice
    {
        $id = $this->access->find($actor, $uuid)->id;

        return DB::transaction(function () use ($id, $input, $seenAt): Invoice {
            $invoice = Invoice::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if ($invoice->status !== InvoiceStatus::Draft) {
                throw ValidationException::withMessages(['status' => 'Only a draft can be changed.']);
            }

            StaleEditRule::assertUnchanged($invoice->updated_at, $seenAt);
            $this->writer->write($invoice, Claim::query()->findOrFail($invoice->claim_id), $input);

            return $invoice;
        }, attempts: 3);
    }
}
