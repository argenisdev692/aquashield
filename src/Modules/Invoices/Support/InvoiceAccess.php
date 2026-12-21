<?php

declare(strict_types=1);

namespace Modules\Invoices\Support;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\Invoices\Models\Invoice;
use Shared\Domain\Ports\ClaimDirectory;

/** One invoice, reached through the claim's own row rule. */
final readonly class InvoiceAccess
{
    public function __construct(private ClaimDirectory $claims) {}

    /**
     * @throws ModelNotFoundException<Invoice> unknown invoice, or its claim is deleted
     * @throws AuthorizationException the claim is someone else's
     */
    public function find(User $actor, string $uuid, bool $withTrashed = false): Invoice
    {
        $query = Invoice::query()->with('claim:id,uuid')->where('uuid', $uuid);

        if ($withTrashed) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        $invoice = $query->firstOrFail();

        if ($invoice->claim === null) {
            throw (new ModelNotFoundException)->setModel(Invoice::class);
        }

        $this->claims->reach($actor->id, $invoice->claim->uuid);

        return $invoice;
    }
}
