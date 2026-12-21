<?php

declare(strict_types=1);

namespace Modules\Invoices\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Modules\Invoices\Actions\ChangeInvoiceStatusAction;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Http\Requests\MoveInvoiceStatusRequest;

/** The status moves of the screen. The route names the move, never the body. */
final readonly class InvoiceStatusController
{
    public function __construct(private ChangeInvoiceStatusAction $change) {}

    public function send(MoveInvoiceStatusRequest $request, string $uuid): RedirectResponse
    {
        return $this->move($request, $uuid, InvoiceStatus::Sent, 'Invoice sent.');
    }

    public function reopen(MoveInvoiceStatusRequest $request, string $uuid): RedirectResponse
    {
        return $this->move($request, $uuid, InvoiceStatus::Draft, 'Invoice reopened as a draft.');
    }

    public function pay(MoveInvoiceStatusRequest $request, string $uuid): RedirectResponse
    {
        return $this->move($request, $uuid, InvoiceStatus::Paid, 'Invoice marked as paid.');
    }

    public function cancel(MoveInvoiceStatusRequest $request, string $uuid): RedirectResponse
    {
        return $this->move($request, $uuid, InvoiceStatus::Cancelled, 'Invoice cancelled.');
    }

    private function move(MoveInvoiceStatusRequest $request, string $uuid, InvoiceStatus $next, string $done): RedirectResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $this->change->execute($actor, $uuid, $next, $request->seenAt());

        return back()->with('status', $done);
    }
}
