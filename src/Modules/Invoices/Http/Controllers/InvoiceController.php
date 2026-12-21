<?php

declare(strict_types=1);

namespace Modules\Invoices\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response as InertiaResponse;
use Modules\Invoices\Actions\CreateInvoiceAction;
use Modules\Invoices\Actions\DeleteInvoiceAction;
use Modules\Invoices\Actions\UpdateInvoiceAction;
use Modules\Invoices\Data\InvoiceCollectionData;
use Modules\Invoices\Data\InvoiceDetailData;
use Modules\Invoices\Data\InvoiceFilterData;
use Modules\Invoices\Enums\InvoiceStatus;
use Modules\Invoices\Http\Requests\BulkDeleteInvoicesRequest;
use Modules\Invoices\Http\Requests\BulkRestoreInvoicesRequest;
use Modules\Invoices\Http\Requests\StoreInvoiceRequest;
use Modules\Invoices\Http\Requests\UpdateInvoiceRequest;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Queries\InvoiceSourceQuery;
use Modules\Invoices\Support\InvoiceAccess;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;

/** Inertia transport for invoices. Row access is the claim's rule, as on the API. */
final readonly class InvoiceController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = InvoiceFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = Invoice::query()
            ->visibleTo($actor)
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('Invoices/Index', [
            'invoices' => InvoiceCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateInvoice->value),
            'canView' => $actor->can(Permission::ViewInvoice->value),
            'canUpdate' => $actor->can(Permission::UpdateInvoice->value),
            'canDelete' => $actor->can(Permission::DeleteInvoice->value),
            'canRestore' => $actor->can(Permission::RestoreInvoice->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteInvoice->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreInvoice->value),
            'canExport' => $actor->can(Permission::ExportInvoice->value),
        ]);
    }

    /** `?claim=` picks the claim; `?estimate=` picks which of its approved estimates is billed. */
    public function create(Request $request, InvoiceSourceQuery $starts): InertiaResponse
    {
        $claimUuid = $this->uuidParameter($request, 'claim');
        $start = $starts->for($this->actor($request), $claimUuid, $this->uuidParameter($request, 'estimate'));

        return inertia('Invoices/Create', [
            'claim' => $start['claim'] ?? null,
            // A claim was asked for that has no approved estimate, or is not theirs.
            'claimNotReady' => $claimUuid !== null && $start === null,
            'source' => $start['source'] ?? null,
            'today' => now((string) config('claims.timezone'))->toDateString(),
        ]);
    }

    /** Includes deleted invoices: the screen offers to restore them. */
    public function show(Request $request, InvoiceAccess $access, string $uuid): InertiaResponse
    {
        $actor = $this->actor($request);
        $invoice = $access->find($actor, $uuid, withTrashed: true);
        $data = $this->detail($invoice->id);
        $live = $data->summary->deletedAt === null;
        $status = $invoice->status;
        $can = static fn (Permission $permission): bool => $live && $actor->can($permission->value);
        $canMove = static fn (InvoiceStatus $next): bool => $status->canBecome($next) && $can(Permission::UpdateInvoice);

        return inertia('Invoices/Show', [
            'invoice' => $data,
            'canUpdate' => $status === InvoiceStatus::Draft && $can(Permission::UpdateInvoice),
            'canSend' => $data->items !== [] && $canMove(InvoiceStatus::Sent),
            'canReopen' => $canMove(InvoiceStatus::Draft),
            'canPay' => $canMove(InvoiceStatus::Paid),
            'canCancel' => $canMove(InvoiceStatus::Cancelled),
            'canDelete' => $invoice->isDeletable() && $can(Permission::DeleteInvoice),
            'canRestore' => ! $live && $actor->can(Permission::RestoreInvoice->value),
            // Each has its own right; without it the reference is text, not a dead link.
            'canViewClaim' => $actor->can(Permission::ViewClaim->value),
            'canViewEstimate' => $actor->can(Permission::ViewEstimate->value),
        ]);
    }

    public function edit(Request $request, InvoiceAccess $access, string $uuid): InertiaResponse|RedirectResponse
    {
        $invoice = $access->find($this->actor($request), $uuid);

        if ($invoice->status !== InvoiceStatus::Draft) {
            return to_route('invoices.show', ['uuid' => $uuid])->with('status', 'Only a draft can be changed.');
        }

        return inertia('Invoices/Edit', ['invoice' => $this->detail($invoice->id)]);
    }

    public function store(StoreInvoiceRequest $request, CreateInvoiceAction $create): RedirectResponse
    {
        $invoice = $create->execute($this->actor($request), $request->content(), $request->claimUuid(), $request->estimateUuid(), $request->idempotencyKey());

        return to_route('invoices.show', ['uuid' => $invoice->uuid])->with('status', 'Invoice created.');
    }

    public function update(UpdateInvoiceRequest $request, UpdateInvoiceAction $update, string $uuid): RedirectResponse
    {
        $update->execute($this->actor($request), $uuid, $request->content(), $request->seenAt());

        return to_route('invoices.show', ['uuid' => $uuid])->with('status', 'Invoice updated.');
    }

    public function destroy(Request $request, DeleteInvoiceAction $delete, string $uuid): RedirectResponse
    {
        $delete->execute($this->actor($request), $uuid);

        return back()->with('status', 'Invoice deleted.');
    }

    public function restore(Request $request, InvoiceAccess $access, string $uuid): RedirectResponse
    {
        $actor = $this->actor($request);
        $access->find($actor, $uuid, withTrashed: true);

        abort_if(Invoice::query()->visibleTo($actor)->restoreEach([$uuid]) === 0, 404);

        return back()->with('status', 'Invoice restored.');
    }

    public function bulkDelete(BulkDeleteInvoicesRequest $request): RedirectResponse
    {
        // Sent and paid invoices, and any with a payment on them, are skipped, like ids out of reach.
        $affected = Invoice::query()
            ->visibleTo($this->actor($request))
            ->deletable()
            ->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreInvoicesRequest $request): RedirectResponse
    {
        $affected = Invoice::query()
            ->visibleTo($this->actor($request))
            ->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'restored'));
    }

    private function detail(int $id): InvoiceDetailData
    {
        return InvoiceDetailData::fromModel(Invoice::query()->withTrashed()->withDetailRelations()->findOrFail($id));
    }

    private function uuidParameter(Request $request, string $name): ?string
    {
        $value = $request->query($name);

        return is_string($value) && Str::isUuid($value) ? $value : null;
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }

    private function summary(int $affected, string $verb): string
    {
        return $affected.' '.($affected === 1 ? 'invoice' : 'invoices').' '.$verb.'.';
    }
}
