<?php

declare(strict_types=1);

namespace Modules\ServiceCategories\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\ServiceCategories\Actions\DeleteServiceCategoriesAction;
use Modules\ServiceCategories\Data\ServiceCategoryCollectionData;
use Modules\ServiceCategories\Data\ServiceCategoryDetailData;
use Modules\ServiceCategories\Data\ServiceCategoryFilterData;
use Modules\ServiceCategories\Http\Requests\BulkDeleteServiceCategoriesRequest;
use Modules\ServiceCategories\Http\Requests\BulkRestoreServiceCategoriesRequest;
use Modules\ServiceCategories\Http\Requests\StoreServiceCategoryRequest;
use Modules\ServiceCategories\Http\Requests\UpdateServiceCategoryRequest;
use Modules\ServiceCategories\Models\ServiceCategory;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the service category catalogue. */
final readonly class ServiceCategoryController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = ServiceCategoryFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = ServiceCategory::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('ServiceCategories/Index', [
            'serviceCategories' => ServiceCategoryCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateServiceCategory->value),
            'canView' => $actor->can(Permission::ViewServiceCategory->value),
            'canUpdate' => $actor->can(Permission::UpdateServiceCategory->value),
            'canDelete' => $actor->can(Permission::DeleteServiceCategory->value),
            'canRestore' => $actor->can(Permission::RestoreServiceCategory->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteServiceCategory->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreServiceCategory->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(ServiceCategory::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('ServiceCategories/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $serviceCategory = ServiceCategory::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $serviceCategory->deleted_at !== null;

        return inertia('ServiceCategories/Show', [
            'serviceCategory' => ServiceCategoryDetailData::fromModel($serviceCategory),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateServiceCategory->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteServiceCategory->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreServiceCategory->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $serviceCategory = ServiceCategory::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('ServiceCategories/Edit', [
            'serviceCategory' => ServiceCategoryDetailData::fromModel($serviceCategory),
        ]);
    }

    public function store(StoreServiceCategoryRequest $request): RedirectResponse
    {
        $serviceCategory = new ServiceCategory;
        // Server-owned: never mass assignable, never read from the payload.
        $serviceCategory->user_id = (int) $this->actor($request)->id;
        $serviceCategory->saveUnique($request->validated());

        return to_route('service-categories.show', ['uuid' => $serviceCategory->uuid])
            ->with('status', 'Service category created.');
    }

    public function update(UpdateServiceCategoryRequest $request, string $uuid): RedirectResponse
    {
        $serviceCategory = ServiceCategory::query()->where('uuid', $uuid)->firstOrFail();
        $serviceCategory->saveUnique($request->validated());

        return to_route('service-categories.show', ['uuid' => $serviceCategory->uuid])
            ->with('status', 'Service category updated.');
    }

    public function destroy(DeleteServiceCategoriesAction $delete, string $uuid): RedirectResponse
    {
        if ($delete->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Service category deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (ServiceCategory::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Service category restored.');
    }

    public function bulkDelete(BulkDeleteServiceCategoriesRequest $request, DeleteServiceCategoriesAction $delete): RedirectResponse
    {
        $affected = $delete->execute(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreServiceCategoriesRequest $request): RedirectResponse
    {
        $affected = ServiceCategory::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'service category' : 'service categories').' '.$verb.'.';
    }
}
