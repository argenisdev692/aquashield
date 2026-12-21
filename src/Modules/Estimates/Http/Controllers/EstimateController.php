<?php

declare(strict_types=1);

namespace Modules\Estimates\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response as InertiaResponse;
use Modules\Estimates\Actions\CreateEstimateAction;
use Modules\Estimates\Actions\DeleteEstimateAction;
use Modules\Estimates\Actions\UpdateEstimateAction;
use Modules\Estimates\Data\EstimateCollectionData;
use Modules\Estimates\Data\EstimateDetailData;
use Modules\Estimates\Data\EstimateFilterData;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Http\Requests\BulkDeleteEstimatesRequest;
use Modules\Estimates\Http\Requests\BulkRestoreEstimatesRequest;
use Modules\Estimates\Http\Requests\StoreEstimateRequest;
use Modules\Estimates\Http\Requests\UpdateEstimateRequest;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Queries\EstimateClaimOptionsQuery;
use Modules\Estimates\Support\EstimateAccess;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;

/** Inertia transport for estimates. Row access is the claim's rule, as on the API. */
final readonly class EstimateController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = EstimateFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = Estimate::query()
            ->visibleTo($actor)
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('Estimates/Index', [
            'estimates' => EstimateCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateEstimate->value),
            'canView' => $actor->can(Permission::ViewEstimate->value),
            'canUpdate' => $actor->can(Permission::UpdateEstimate->value),
            'canDelete' => $actor->can(Permission::DeleteEstimate->value),
            'canRestore' => $actor->can(Permission::RestoreEstimate->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteEstimate->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreEstimate->value),
            'canExport' => $actor->can(Permission::ExportEstimate->value),
        ]);
    }

    /** `?claim=` preselects a claim; `?parent=` opens a supplement to an approved estimate. */
    public function create(Request $request, EstimateClaimOptionsQuery $claims, EstimateAccess $access): InertiaResponse
    {
        $actor = $this->actor($request);
        $parentUuid = $this->uuidParameter($request, 'parent');

        // The screen shows the whole parent estimate, so it takes the right to read one.
        abort_if($parentUuid !== null && ! $actor->can(Permission::ViewEstimate->value), 403);

        $parent = $parentUuid === null ? null : $this->detail($access->find($actor, $parentUuid)->id);
        $claimUuid = $parent?->summary->claimUuid ?? $this->uuidParameter($request, 'claim');
        $claim = $claimUuid === null ? null : $claims->find($actor, $claimUuid);

        return inertia('Estimates/Create', [
            'claim' => $claim,
            'claimNotReady' => $claimUuid !== null && $claim === null,
            'parent' => $parent,
        ]);
    }

    /** Includes deleted estimates: the screen offers to restore them. */
    public function show(Request $request, EstimateAccess $access, string $uuid): InertiaResponse
    {
        $actor = $this->actor($request);
        $estimate = $access->find($actor, $uuid, withTrashed: true);
        $data = $this->detail($estimate->id);
        $live = $data->summary->deletedAt === null;
        $status = $estimate->status;
        $can = static fn (Permission $permission): bool => $live && $actor->can($permission->value);

        return inertia('Estimates/Show', [
            'estimate' => $data,
            'canUpdate' => $status === EstimateStatus::Draft && $can(Permission::UpdateEstimate),
            'canSend' => $status === EstimateStatus::Draft && $data->items !== [] && $can(Permission::UpdateEstimate),
            'canReopen' => $status->canBecome(EstimateStatus::Draft) && $can(Permission::UpdateEstimate),
            // The author never signs off their own figures (ChangeEstimateStatusAction).
            'canDecide' => $status === EstimateStatus::Sent && $estimate->created_by !== $actor->id && $can(Permission::ApproveEstimate),
            'canDelete' => in_array($status, [EstimateStatus::Draft, EstimateStatus::Rejected], true) && $can(Permission::DeleteEstimate),
            'canRestore' => ! $live && $actor->can(Permission::RestoreEstimate->value),
            'canSupplement' => $status === EstimateStatus::Approved && $data->summary->parentUuid === null && $can(Permission::CreateEstimate),
            // The claim screen has its own right; without it the reference is text, not a dead link.
            'canViewClaim' => $actor->can(Permission::ViewClaim->value),
        ]);
    }

    public function edit(Request $request, EstimateAccess $access, string $uuid): InertiaResponse|RedirectResponse
    {
        $estimate = $access->find($this->actor($request), $uuid);

        if ($estimate->status !== EstimateStatus::Draft) {
            return to_route('estimates.show', ['uuid' => $uuid])->with('status', 'Only a draft can be changed.');
        }

        return inertia('Estimates/Edit', ['estimate' => $this->detail($estimate->id)]);
    }

    public function store(StoreEstimateRequest $request, CreateEstimateAction $create): RedirectResponse
    {
        $estimate = $create->execute($this->actor($request), $request->validated());

        return to_route('estimates.show', ['uuid' => $estimate->uuid])->with('status', 'Estimate created.');
    }

    public function update(UpdateEstimateRequest $request, UpdateEstimateAction $update, string $uuid): RedirectResponse
    {
        $update->execute($this->actor($request), $uuid, $request->validated());

        return to_route('estimates.show', ['uuid' => $uuid])->with('status', 'Estimate updated.');
    }

    public function destroy(Request $request, DeleteEstimateAction $delete, string $uuid): RedirectResponse
    {
        $delete->execute($this->actor($request), $uuid);

        return back()->with('status', 'Estimate deleted.');
    }

    public function restore(Request $request, EstimateAccess $access, string $uuid): RedirectResponse
    {
        $actor = $this->actor($request);
        $access->find($actor, $uuid, withTrashed: true);

        abort_if(Estimate::query()->visibleTo($actor)->restoreEach([$uuid]) === 0, 404);

        return back()->with('status', 'Estimate restored.');
    }

    public function bulkDelete(BulkDeleteEstimatesRequest $request): RedirectResponse
    {
        // Sent and approved estimates are skipped, like ids out of reach.
        $affected = Estimate::query()
            ->visibleTo($this->actor($request))
            ->deletable()
            ->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreEstimatesRequest $request): RedirectResponse
    {
        $affected = Estimate::query()
            ->visibleTo($this->actor($request))
            ->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'restored'));
    }

    private function detail(int $id): EstimateDetailData
    {
        return EstimateDetailData::fromModel(Estimate::query()->withTrashed()->withDetailRelations()->findOrFail($id));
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
        return $affected.' '.($affected === 1 ? 'estimate' : 'estimates').' '.$verb.'.';
    }
}
