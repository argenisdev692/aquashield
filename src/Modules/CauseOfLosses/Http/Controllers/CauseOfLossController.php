<?php

declare(strict_types=1);

namespace Modules\CauseOfLosses\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\CauseOfLosses\Data\CauseOfLossCollectionData;
use Modules\CauseOfLosses\Data\CauseOfLossDetailData;
use Modules\CauseOfLosses\Data\CauseOfLossFilterData;
use Modules\CauseOfLosses\Http\Requests\BulkDeleteCauseOfLossesRequest;
use Modules\CauseOfLosses\Http\Requests\BulkRestoreCauseOfLossesRequest;
use Modules\CauseOfLosses\Http\Requests\StoreCauseOfLossRequest;
use Modules\CauseOfLosses\Http\Requests\UpdateCauseOfLossRequest;
use Modules\CauseOfLosses\Models\CauseOfLoss;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the cause of loss catalogue. */
final readonly class CauseOfLossController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = CauseOfLossFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = CauseOfLoss::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('CauseOfLosses/Index', [
            'causeOfLosses' => CauseOfLossCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateCauseOfLoss->value),
            'canView' => $actor->can(Permission::ViewCauseOfLoss->value),
            'canUpdate' => $actor->can(Permission::UpdateCauseOfLoss->value),
            'canDelete' => $actor->can(Permission::DeleteCauseOfLoss->value),
            'canRestore' => $actor->can(Permission::RestoreCauseOfLoss->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteCauseOfLoss->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreCauseOfLoss->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(CauseOfLoss::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('CauseOfLosses/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $causeOfLoss = CauseOfLoss::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $causeOfLoss->deleted_at !== null;

        return inertia('CauseOfLosses/Show', [
            'causeOfLoss' => CauseOfLossDetailData::fromModel($causeOfLoss),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateCauseOfLoss->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteCauseOfLoss->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreCauseOfLoss->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $causeOfLoss = CauseOfLoss::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('CauseOfLosses/Edit', [
            'causeOfLoss' => CauseOfLossDetailData::fromModel($causeOfLoss),
        ]);
    }

    public function store(StoreCauseOfLossRequest $request): RedirectResponse
    {
        $causeOfLoss = new CauseOfLoss;
        $causeOfLoss->saveUnique($request->validated());

        return to_route('cause-of-losses.show', ['uuid' => $causeOfLoss->uuid])
            ->with('status', 'Cause of loss created.');
    }

    public function update(UpdateCauseOfLossRequest $request, string $uuid): RedirectResponse
    {
        $causeOfLoss = CauseOfLoss::query()->where('uuid', $uuid)->firstOrFail();
        $causeOfLoss->saveUnique($request->validated());

        return to_route('cause-of-losses.show', ['uuid' => $causeOfLoss->uuid])
            ->with('status', 'Cause of loss updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (CauseOfLoss::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Cause of loss deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (CauseOfLoss::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Cause of loss restored.');
    }

    public function bulkDelete(BulkDeleteCauseOfLossesRequest $request): RedirectResponse
    {
        $affected = CauseOfLoss::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreCauseOfLossesRequest $request): RedirectResponse
    {
        $affected = CauseOfLoss::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'cause of loss' : 'causes of loss').' '.$verb.'.';
    }
}
