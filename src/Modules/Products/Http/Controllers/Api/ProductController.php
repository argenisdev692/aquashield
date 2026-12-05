<?php

declare(strict_types=1);

namespace Modules\Products\Http\Controllers\Api;

use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
use Shared\Application\DTOs\CatalogBulkResultData;
use Shared\Application\DTOs\SelectOptionData;

/** Sanctum JSON surface of products. Same rules, data and permissions as the web. */
final readonly class ProductController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match the name, description or unit.')]
    #[Parameter('query', 'category', type: 'string', format: 'uuid', description: 'Category UUID.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'product_name', description: 'One of: product_name, price, unit, category, created_at, updated_at; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = ProductFilterData::forTableQuery($request->query());

        $page = Product::query()
            ->matching($filters)
            ->withCategory()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(ProductCollectionData::fromPaginator($page));
    }

    /**
     * Active categories a product can be listed under.
     *
     * @response list<SelectOptionData>
     */
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    public function categories(): JsonResponse
    {
        return response()->json(CategoryProduct::options());
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreProductRequest $request, SaveProductAction $save): JsonResponse
    {
        return response()->json($this->detail($save->execute($request->validated())->uuid), 201);
    }

    #[PathParameter('uuid', description: 'Product UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(string $uuid): JsonResponse
    {
        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Product UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateProductRequest $request, SaveProductAction $save, string $uuid): JsonResponse
    {
        $save->execute($request->validated(), $uuid);

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Product UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function destroy(string $uuid): Response
    {
        if (Product::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Product UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'The category is deleted', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function restore(RestoreProductsAction $restore, string $uuid): JsonResponse
    {
        if ($restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteProductsRequest $request): JsonResponse
    {
        $affected = Product::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreProductsRequest $request, RestoreProductsAction $restore): JsonResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** Deleted records are readable, so a client can offer to restore them. */
    private function detail(string $uuid): ProductDetailData
    {
        return ProductDetailData::fromModel(Product::query()
            ->withCategory()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail());
    }
}
