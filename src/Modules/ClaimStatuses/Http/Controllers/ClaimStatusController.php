<?php

declare(strict_types=1);

namespace Modules\ClaimStatuses\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\ClaimStatuses\Data\ClaimStatusCollectionData;
use Modules\ClaimStatuses\Data\ClaimStatusDetailData;
use Modules\ClaimStatuses\Data\ClaimStatusFilterData;
use Modules\ClaimStatuses\Http\Requests\BulkDeleteClaimStatusesRequest;
use Modules\ClaimStatuses\Http\Requests\BulkRestoreClaimStatusesRequest;
use Modules\ClaimStatuses\Http\Requests\StoreClaimStatusRequest;
use Modules\ClaimStatuses\Http\Requests\UpdateClaimStatusRequest;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the claim status catalogue. */
final readonly class ClaimStatusController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = ClaimStatusFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = ClaimStatus::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('ClaimStatuses/Index', [
            'claimStatuses' => ClaimStatusCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateClaimStatus->value),
            'canView' => $actor->can(Permission::ViewClaimStatus->value),
            'canUpdate' => $actor->can(Permission::UpdateClaimStatus->value),
            'canDelete' => $actor->can(Permission::DeleteClaimStatus->value),
            'canRestore' => $actor->can(Permission::RestoreClaimStatus->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteClaimStatus->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreClaimStatus->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(ClaimStatus::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('ClaimStatuses/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $claimStatus = ClaimStatus::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $claimStatus->deleted_at !== null;

        return inertia('ClaimStatuses/Show', [
            'claimStatus' => ClaimStatusDetailData::fromModel($claimStatus),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateClaimStatus->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteClaimStatus->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreClaimStatus->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $claimStatus = ClaimStatus::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('ClaimStatuses/Edit', [
            'claimStatus' => ClaimStatusDetailData::fromModel($claimStatus),
        ]);
    }

    public function store(StoreClaimStatusRequest $request): RedirectResponse
    {
        $claimStatus = new ClaimStatus;
        $claimStatus->saveUnique($request->validated());

        return to_route('claim-statuses.show', ['uuid' => $claimStatus->uuid])
            ->with('status', 'Claim status created.');
    }

    public function update(UpdateClaimStatusRequest $request, string $uuid): RedirectResponse
    {
        $claimStatus = ClaimStatus::query()->where('uuid', $uuid)->firstOrFail();
        $claimStatus->saveUnique($request->validated());

        return to_route('claim-statuses.show', ['uuid' => $claimStatus->uuid])
            ->with('status', 'Claim status updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (ClaimStatus::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Claim status deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (ClaimStatus::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Claim status restored.');
    }

    public function bulkDelete(BulkDeleteClaimStatusesRequest $request): RedirectResponse
    {
        $affected = ClaimStatus::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreClaimStatusesRequest $request): RedirectResponse
    {
        $affected = ClaimStatus::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'restored'));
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
        return $affected.' '.($affected === 1 ? 'claim status' : 'claim statuses').' '.$verb.'.';
    }
}
