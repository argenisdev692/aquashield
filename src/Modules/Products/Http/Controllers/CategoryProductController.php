<?php

declare(strict_types=1);

namespace Modules\Products\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\Products\Actions\DeleteCategoryProductsAction;
use Modules\Products\Data\CategoryProductCollectionData;
use Modules\Products\Data\CategoryProductDetailData;
use Modules\Products\Data\CategoryProductFilterData;
use Modules\Products\Http\Requests\BulkDeleteCategoryProductsRequest;
use Modules\Products\Http\Requests\BulkRestoreCategoryProductsRequest;
use Modules\Products\Http\Requests\StoreCategoryProductRequest;
use Modules\Products\Http\Requests\UpdateCategoryProductRequest;
use Modules\Products\Models\CategoryProduct;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Inertia transport for the product category catalogue. */
final readonly class CategoryProductController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = CategoryProductFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = CategoryProduct::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('CategoryProducts/Index', [
            'categoryProducts' => CategoryProductCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateCategoryProduct->value),
            'canView' => $actor->can(Permission::ViewCategoryProduct->value),
            'canUpdate' => $actor->can(Permission::UpdateCategoryProduct->value),
            'canDelete' => $actor->can(Permission::DeleteCategoryProduct->value),
            'canRestore' => $actor->can(Permission::RestoreCategoryProduct->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteCategoryProduct->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreCategoryProduct->value),
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(CategoryProduct::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('CategoryProducts/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $categoryProduct = CategoryProduct::query()->withListRelations()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid)->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $categoryProduct->deleted_at !== null;

        return inertia('CategoryProducts/Show', [
            'categoryProduct' => CategoryProductDetailData::fromModel($categoryProduct),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateCategoryProduct->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteCategoryProduct->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreCategoryProduct->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $categoryProduct = CategoryProduct::query()->withListRelations()->where('uuid', $uuid)->firstOrFail();

        return inertia('CategoryProducts/Edit', [
            'categoryProduct' => CategoryProductDetailData::fromModel($categoryProduct),
        ]);
    }

    public function store(StoreCategoryProductRequest $request): RedirectResponse
    {
        $categoryProduct = new CategoryProduct;
        $categoryProduct->saveUnique($request->validated());

        return to_route('category-products.show', ['uuid' => $categoryProduct->uuid])
            ->with('status', 'Product category created.');
    }

    public function update(UpdateCategoryProductRequest $request, string $uuid): RedirectResponse
    {
        $categoryProduct = CategoryProduct::query()->where('uuid', $uuid)->firstOrFail();
        $categoryProduct->saveUnique($request->validated());

        return to_route('category-products.show', ['uuid' => $categoryProduct->uuid])
            ->with('status', 'Product category updated.');
    }

    public function destroy(DeleteCategoryProductsAction $delete, string $uuid): RedirectResponse
    {
        if ($delete->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Product category deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (CategoryProduct::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Product category restored.');
    }

    public function bulkDelete(BulkDeleteCategoryProductsRequest $request, DeleteCategoryProductsAction $delete): RedirectResponse
    {
        $affected = $delete->execute(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreCategoryProductsRequest $request): RedirectResponse
    {
        $affected = CategoryProduct::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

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
        return $affected.' '.($affected === 1 ? 'product category' : 'product categories').' '.$verb.'.';
    }
}
