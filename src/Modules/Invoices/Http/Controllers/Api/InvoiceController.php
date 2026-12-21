<?php

declare(strict_types=1);

namespace Modules\Invoices\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Invoices\Actions\CreateInvoiceAction;
use Modules\Invoices\Actions\DeleteInvoiceAction;
use Modules\Invoices\Actions\UpdateInvoiceAction;
use Modules\Invoices\Data\InvoiceCollectionData;
use Modules\Invoices\Data\InvoiceDetailData;
use Modules\Invoices\Data\InvoiceFilterData;
use Modules\Invoices\Http\Requests\BulkDeleteInvoicesRequest;
use Modules\Invoices\Http\Requests\BulkRestoreInvoicesRequest;
use Modules\Invoices\Http\Requests\StoreInvoiceRequest;
use Modules\Invoices\Http\Requests\UpdateInvoiceRequest;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Support\InvoiceAccess;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;

/**
 * Invoices. Without `MANAGE_ALL_CLAIM` a caller reaches only the invoices of
 * the claims they referred.
 */
final readonly class InvoiceController
{
    #[Parameter('query', 'search', type: 'string', description: 'Invoice number, billed name, or every word matching the claim number, claimant or address.')]
    #[Parameter('query', 'status', type: 'string', description: 'draft, sent, paid or cancelled.')]
    #[Parameter('query', 'claim', type: 'string', format: 'uuid')]
    #[Parameter('query', 'date_from', type: 'string', format: 'date', description: 'First invoice date, inclusive.')]
    #[Parameter('query', 'date_to', type: 'string', format: 'date', description: 'Last invoice date, inclusive.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: '-created_at', description: 'One of: created_at, invoice_date, total, balance_due; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): InvoiceCollectionData
    {
        $filters = InvoiceFilterData::forTableQuery($request->query());

        return InvoiceCollectionData::fromPaginator(Invoice::query()
            ->visibleTo($this->actor($request))
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page));
    }

    /**
     * Send `idempotency_key`, a UUID made once per invoice, and repeat it when the answer never arrived:
     * the invoice the first request made comes back instead of a second one.
     */
    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, or the estimate is not an approved one of the claim', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreInvoiceRequest $request, CreateInvoiceAction $create): JsonResponse
    {
        $invoice = $create->execute($this->actor($request), $request->content(), $request->claimUuid(), $request->estimateUuid(), $request->idempotencyKey());

        return response()->json($this->detail($invoice->id), 201);
    }

    #[PathParameter('uuid', description: 'Invoice UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(Request $request, InvoiceAccess $access, string $uuid): InvoiceDetailData
    {
        return $this->detail($access->find($this->actor($request), $uuid, withTrashed: true)->id);
    }

    #[PathParameter('uuid', description: 'Invoice UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, not a draft, or changed since it was read', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateInvoiceRequest $request, UpdateInvoiceAction $update, string $uuid): InvoiceDetailData
    {
        return $this->detail($update->execute($this->actor($request), $uuid, $request->content(), $request->seenAt())->id);
    }

    #[PathParameter('uuid', description: 'Invoice UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Only a draft or cancelled invoice with no payment on it can be deleted', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function destroy(Request $request, DeleteInvoiceAction $delete, string $uuid): Response
    {
        $delete->execute($this->actor($request), $uuid);

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Invoice UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found, or not deleted', type: 'array{message: string}')]
    public function restore(Request $request, InvoiceAccess $access, string $uuid): JsonResponse
    {
        $actor = $this->actor($request);
        $id = $access->find($actor, $uuid, withTrashed: true)->id;

        abort_if(Invoice::query()->visibleTo($actor)->restoreEach([$uuid]) === 0, 404);

        return response()->json($this->detail($id));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteInvoicesRequest $request): JsonResponse
    {
        // Sent and paid invoices, and any with a payment on them, are skipped, like ids out of reach.
        return response()->json(new CatalogBulkResultData(Invoice::query()
            ->visibleTo($this->actor($request))
            ->deletable()
            ->deleteEach(BulkUuidsData::from($request->validated())->uuids)));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreInvoicesRequest $request): JsonResponse
    {
        return response()->json(new CatalogBulkResultData(Invoice::query()
            ->visibleTo($this->actor($request))
            ->restoreEach(BulkUuidsData::from($request->validated())->uuids)));
    }

    private function detail(int $id): InvoiceDetailData
    {
        return InvoiceDetailData::fromModel(Invoice::query()->withTrashed()->withDetailRelations()->findOrFail($id));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }
}
