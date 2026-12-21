<?php

declare(strict_types=1);

namespace Modules\Invoices\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Invoices\Actions\ChangeInvoiceStatusAction;
use Modules\Invoices\Data\InvoiceDetailData;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Http\Requests\MoveInvoiceStatusRequest;
use Modules\Invoices\Models\Invoice;

/** Send, reopen, pay and cancel. The route names the move, never the request body. */
final readonly class InvoiceStatusController
{
    public function __construct(private ChangeInvoiceStatusAction $change) {}

    /** Draft to sent. */
    #[PathParameter('uuid', description: 'Invoice UUID.', type: 'string', format: 'uuid')]
    #[BodyParameter('updated_at', description: 'The version you reviewed.', type: 'string', format: 'date-time')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not allowed from this status, no lines, or changed since it was read', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function send(MoveInvoiceStatusRequest $request, string $uuid): JsonResponse
    {
        return $this->move($request, $uuid, InvoiceStatus::Sent);
    }

    /** Sent back to draft. */
    #[PathParameter('uuid', description: 'Invoice UUID.', type: 'string', format: 'uuid')]
    #[BodyParameter('updated_at', description: 'The version you reviewed.', type: 'string', format: 'date-time')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not allowed from this status, or changed since it was read', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function reopen(MoveInvoiceStatusRequest $request, string $uuid): JsonResponse
    {
        return $this->move($request, $uuid, InvoiceStatus::Draft);
    }

    /** Sent to paid in full, which is final. */
    #[PathParameter('uuid', description: 'Invoice UUID.', type: 'string', format: 'uuid')]
    #[BodyParameter('updated_at', description: 'The version you reviewed. Required.', type: 'string', format: 'date-time')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not allowed from this status, no `updated_at`, or changed since it was read', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function pay(MoveInvoiceStatusRequest $request, string $uuid): JsonResponse
    {
        return $this->move($request, $uuid, InvoiceStatus::Paid);
    }

    /** Draft or sent to cancelled, which is final. */
    #[PathParameter('uuid', description: 'Invoice UUID.', type: 'string', format: 'uuid')]
    #[BodyParameter('updated_at', description: 'The version you reviewed. Required.', type: 'string', format: 'date-time')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Not allowed from this status, no `updated_at`, or changed since it was read', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function cancel(MoveInvoiceStatusRequest $request, string $uuid): JsonResponse
    {
        return $this->move($request, $uuid, InvoiceStatus::Cancelled);
    }

    private function move(MoveInvoiceStatusRequest $request, string $uuid, InvoiceStatus $next): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $invoice = $this->change->execute($actor, $uuid, $next, $request->seenAt());

        // A `Data` returned from a POST would answer 201, and nothing is created here.
        return response()->json(InvoiceDetailData::fromModel(Invoice::query()->withDetailRelations()->findOrFail($invoice->id)));
    }
}
