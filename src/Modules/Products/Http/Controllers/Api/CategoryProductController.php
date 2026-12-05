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
use Shared\Application\DTOs\CatalogBulkResultData;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Sanctum JSON surface of the product category catalogue. Same rules, data and permissions as the web. */
final readonly class CategoryProductController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match a searchable column.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'category_product_name', description: 'One of: category_product_name, created_at, updated_at; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = CategoryProductFilterData::forTableQuery($request->query());

        $page = CategoryProduct::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(CategoryProductCollectionData::fromPaginator($page));
    }

    /** Is this name or phone already used? Only a taken name blocks a save. */
    #[Parameter('query', 'field', type: 'string', description: 'name or phone.')]
    #[Parameter('query', 'value', type: 'string')]
    #[Parameter('query', 'ignore_uuid', type: 'string', description: 'The record being edited.')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(CategoryProduct::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreCategoryProductRequest $request): JsonResponse
    {
        $categoryProduct = new CategoryProduct;
        $categoryProduct->saveUnique($request->validated());

        return response()->json($this->detail($categoryProduct->uuid), 201);
    }

    #[PathParameter('uuid', description: 'Product category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(string $uuid): JsonResponse
    {
        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Product category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateCategoryProductRequest $request, string $uuid): JsonResponse
    {
        CategoryProduct::query()->where('uuid', $uuid)->firstOrFail()->saveUnique($request->validated());

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Product category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'A category still has products', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function destroy(DeleteCategoryProductsAction $delete, string $uuid): Response
    {
        if ($delete->execute([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Product category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function restore(string $uuid): JsonResponse
    {
        if (CategoryProduct::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteCategoryProductsRequest $request, DeleteCategoryProductsAction $delete): JsonResponse
    {
        $affected = $delete->execute(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreCategoryProductsRequest $request): JsonResponse
    {
        $affected = CategoryProduct::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** Deleted records are readable, so a client can offer to restore them. */
    private function detail(string $uuid): CategoryProductDetailData
    {
        return CategoryProductDetailData::fromModel(CategoryProduct::query()
            ->withListRelations()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail());
    }
}
