<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
use Shared\Application\DTOs\CatalogBulkResultData;
use Shared\Application\DTOs\SelectOptionData;

/** Sanctum JSON surface of project types. Same rules, data and permissions as the web. */
final readonly class ProjectTypeController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match the title or description.')]
    #[Parameter('query', 'service_category', type: 'string', format: 'uuid', description: 'Service category UUID.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'title', description: 'One of: title, service_category, created_at, updated_at; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = ProjectTypeFilterData::forTableQuery($request->query());

        $page = ProjectType::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(ProjectTypeCollectionData::fromPaginator($page));
    }

    /**
     * Active service categories a project type can be listed under.
     *
     * @response list<SelectOptionData>
     */
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    public function serviceCategories(): JsonResponse
    {
        return response()->json(ProjectType::serviceCategoryOptions());
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreProjectTypeRequest $request, SaveProjectTypeAction $save): JsonResponse
    {
        $type = $save->execute($request->validated(), $this->actorId($request));

        return response()->json($this->detail($type->uuid), 201);
    }

    #[PathParameter('uuid', description: 'Project type UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(string $uuid): JsonResponse
    {
        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Project type UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateProjectTypeRequest $request, SaveProjectTypeAction $save, string $uuid): JsonResponse
    {
        $save->execute($request->validated(), $this->actorId($request), $uuid);

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Project type UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'The project type still has portfolios', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function destroy(DeleteProjectTypesAction $delete, string $uuid): Response
    {
        if ($delete->execute([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Project type UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'The service category is deleted', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function restore(RestoreProjectTypesAction $restore, string $uuid): JsonResponse
    {
        if ($restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, or a project type still has portfolios', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteProjectTypesRequest $request, DeleteProjectTypesAction $delete): JsonResponse
    {
        $affected = $delete->execute(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, or a service category is deleted', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreProjectTypesRequest $request, RestoreProjectTypesAction $restore): JsonResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** Deleted records are readable, so a client can offer to restore them. */
    private function detail(string $uuid): ProjectTypeDetailData
    {
        return ProjectTypeDetailData::fromModel(ProjectType::query()
            ->withListRelations()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail());
    }

    private function actorId(Request $request): int
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor->id;
    }
}
