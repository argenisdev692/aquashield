<?php

declare(strict_types=1);

namespace Modules\Invoices\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Support\InvoiceAccess;

/** Soft deletes one draft or cancelled invoice that holds no payment. */
final readonly class DeleteInvoiceAction
{
    public function __construct(private InvoiceAccess $access) {}

    /** @throws ValidationException */
    public function execute(User $actor, string $uuid): void
    {
        $id = $this->access->find($actor, $uuid)->id;

        // The status is filtered under the row lock, so a send cannot slip in between.
        if (Invoice::query()->whereKey($id)->deletable()->deleteEach([$uuid]) === 0) {
            throw ValidationException::withMessages(['status' => 'Only a draft or cancelled invoice with no payment on it can be deleted.']);
        }
    }
}
