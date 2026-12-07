<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\Portfolios\Actions\DeleteProjectTypesAction;
use Modules\Portfolios\Actions\RestoreProjectTypesAction;
use Modules\Portfolios\Actions\SaveProjectTypeAction;
use Modules\Portfolios\Data\ProjectTypeCollectionData;
use Modules\Portfolios\Data\ProjectTypeDetailData;
use Modules\Portfolios\Data\ProjectTypeFilterData;
use Modules\Portfolios\Http\Requests\BulkDeleteProjectTypesRequest;
use Modules\Portfolios\Http\Requests\BulkRestoreProjectTypesRequest;
use Modules\Portfolios\Http\Requests\StoreProjectTypeRequest;
use Modules\Portfolios\Http\Requests\UpdateProjectTypeRequest;
use Modules\Portfolios\Models\ProjectType;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;

/** Inertia transport for project types. */
final readonly class ProjectTypeController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = ProjectTypeFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = ProjectType::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('ProjectTypes/Index', [
            'projectTypes' => ProjectTypeCollectionData::fromPaginator($page),
            'filters' => $filters,
            'serviceCategories' => ProjectType::serviceCategoryOptions(),
            'canCreate' => $actor->can(Permission::CreateProjectType->value),
            'canView' => $actor->can(Permission::ViewProjectType->value),
            'canUpdate' => $actor->can(Permission::UpdateProjectType->value),
            'canDelete' => $actor->can(Permission::DeleteProjectType->value),
            'canRestore' => $actor->can(Permission::RestoreProjectType->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteProjectType->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreProjectType->value),
        ]);
    }

    public function create(): InertiaResponse
    {
        return inertia('ProjectTypes/Create', ['serviceCategories' => ProjectType::serviceCategoryOptions()]);
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $type = ProjectType::query()
            ->withListRelations()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $type->deleted_at !== null;

        return inertia('ProjectTypes/Show', [
            'projectType' => ProjectTypeDetailData::fromModel($type),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateProjectType->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteProjectType->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreProjectType->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $type = ProjectType::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('ProjectTypes/Edit', [
            'projectType' => ProjectTypeDetailData::fromModel($type),
            'serviceCategories' => ProjectType::serviceCategoryOptions(),
        ]);
    }

    public function store(StoreProjectTypeRequest $request, SaveProjectTypeAction $save): RedirectResponse
    {
        $type = $save->execute($request->validated(), $this->actor($request)->id);

        return to_route('project-types.show', ['uuid' => $type->uuid])->with('status', 'Project type created.');
    }

    public function update(UpdateProjectTypeRequest $request, SaveProjectTypeAction $save, string $uuid): RedirectResponse
    {
        $type = $save->execute($request->validated(), $this->actor($request)->id, $uuid);

        return to_route('project-types.show', ['uuid' => $type->uuid])->with('status', 'Project type updated.');
    }

    public function destroy(DeleteProjectTypesAction $delete, string $uuid): RedirectResponse
    {
        if ($delete->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Project type deleted.');
    }

    public function restore(RestoreProjectTypesAction $restore, string $uuid): RedirectResponse
    {
        if ($restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Project type restored.');
    }

    public function bulkDelete(BulkDeleteProjectTypesRequest $request, DeleteProjectTypesAction $delete): RedirectResponse
    {
        $affected = $delete->execute(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreProjectTypesRequest $request, RestoreProjectTypesAction $restore): RedirectResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'project type' : 'project types').' '.$verb.'.';
    }
}
