<?php

declare(strict_types=1);

namespace Modules\ServiceCategories\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
use Shared\Application\DTOs\CatalogBulkResultData;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Sanctum JSON surface of the service category catalogue. Same rules, data and permissions as the web. */
final readonly class ServiceCategoryController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match a searchable column.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'category', description: 'One of: category, type, created_at, updated_at; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = ServiceCategoryFilterData::forTableQuery($request->query());

        $page = ServiceCategory::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(ServiceCategoryCollectionData::fromPaginator($page));
    }

    /** Is this name or phone already used? Only a taken name blocks a save. */
    #[Parameter('query', 'field', type: 'string', description: 'name or phone.')]
    #[Parameter('query', 'value', type: 'string')]
    #[Parameter('query', 'ignore_uuid', type: 'string', description: 'The record being edited.')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(ServiceCategory::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreServiceCategoryRequest $request): JsonResponse
    {
        $serviceCategory = new ServiceCategory;
        $actor = $request->user();
        // Server-owned: never mass assignable, never read from the payload.
        $serviceCategory->user_id = $actor instanceof User ? (int) $actor->id : null;
        $serviceCategory->saveUnique($request->validated());

        return response()->json($this->detail($serviceCategory->uuid), 201);
    }

    #[PathParameter('uuid', description: 'Service category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(string $uuid): JsonResponse
    {
        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Service category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateServiceCategoryRequest $request, string $uuid): JsonResponse
    {
        ServiceCategory::query()->where('uuid', $uuid)->firstOrFail()->saveUnique($request->validated());

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Service category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'The category still has project types', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function destroy(DeleteServiceCategoriesAction $delete, string $uuid): Response
    {
        if ($delete->execute([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Service category UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function restore(string $uuid): JsonResponse
    {
        if (ServiceCategory::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, or a category still has project types', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteServiceCategoriesRequest $request, DeleteServiceCategoriesAction $delete): JsonResponse
    {
        $affected = $delete->execute(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreServiceCategoriesRequest $request): JsonResponse
    {
        $affected = ServiceCategory::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** Deleted records are readable, so a client can offer to restore them. */
    private function detail(string $uuid): ServiceCategoryDetailData
    {
        return ServiceCategoryDetailData::fromModel(ServiceCategory::query()
            ->withListRelations()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail());
    }
}
