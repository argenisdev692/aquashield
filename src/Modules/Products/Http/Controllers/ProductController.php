<?php

declare(strict_types=1);

namespace Modules\Products\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\Products\Actions\RestoreProductsAction;
use Modules\Products\Actions\SaveProductAction;
use Modules\Products\Data\ProductCollectionData;
use Modules\Products\Data\ProductDetailData;
use Modules\Products\Data\ProductFilterData;
use Modules\Products\Http\Requests\BulkDeleteProductsRequest;
use Modules\Products\Http\Requests\BulkRestoreProductsRequest;
use Modules\Products\Http\Requests\StoreProductRequest;
use Modules\Products\Http\Requests\UpdateProductRequest;
use Modules\Products\Models\CategoryProduct;
use Modules\Products\Models\Product;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;

/** Inertia transport for products. */
final readonly class ProductController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = ProductFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = Product::query()
            ->matching($filters)
            ->withCategory()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('Products/Index', [
            'products' => ProductCollectionData::fromPaginator($page),
            'filters' => $filters,
            'categories' => CategoryProduct::options(),
            'canCreate' => $actor->can(Permission::CreateProduct->value),
            'canView' => $actor->can(Permission::ViewProduct->value),
            'canUpdate' => $actor->can(Permission::UpdateProduct->value),
            'canDelete' => $actor->can(Permission::DeleteProduct->value),
            'canRestore' => $actor->can(Permission::RestoreProduct->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteProduct->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreProduct->value),
        ]);
    }

    public function create(): InertiaResponse
    {
        return inertia('Products/Create', ['categories' => CategoryProduct::options()]);
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $product = Product::query()
            ->withCategory()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail();
        $actor = $this->actor($request);
        $deleted = $product->deleted_at !== null;

        return inertia('Products/Show', [
            'product' => ProductDetailData::fromModel($product),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateProduct->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteProduct->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreProduct->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $product = Product::query()->withCategory()->where('uuid', $uuid)->firstOrFail();

        return inertia('Products/Edit', [
            'product' => ProductDetailData::fromModel($product),
            'categories' => CategoryProduct::options(),
        ]);
    }

    public function store(StoreProductRequest $request, SaveProductAction $save): RedirectResponse
    {
        $product = $save->execute($request->validated());

        return to_route('products.show', ['uuid' => $product->uuid])->with('status', 'Product created.');
    }

    public function update(UpdateProductRequest $request, SaveProductAction $save, string $uuid): RedirectResponse
    {
        $product = $save->execute($request->validated(), $uuid);

        return to_route('products.show', ['uuid' => $product->uuid])->with('status', 'Product updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (Product::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Product deleted.');
    }

    public function restore(RestoreProductsAction $restore, string $uuid): RedirectResponse
    {
        if ($restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Product restored.');
    }

    public function bulkDelete(BulkDeleteProductsRequest $request): RedirectResponse
    {
        $affected = Product::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreProductsRequest $request, RestoreProductsAction $restore): RedirectResponse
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
        return $affected.' '.($affected === 1 ? 'product' : 'products').' '.$verb.'.';
    }
}
