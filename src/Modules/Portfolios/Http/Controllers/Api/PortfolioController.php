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
use Modules\Portfolios\Actions\RestorePortfoliosAction;
use Modules\Portfolios\Actions\SavePortfolioAction;
use Modules\Portfolios\Data\PortfolioCollectionData;
use Modules\Portfolios\Data\PortfolioDetailData;
use Modules\Portfolios\Data\PortfolioFilterData;
use Modules\Portfolios\Http\Requests\BulkDeletePortfoliosRequest;
use Modules\Portfolios\Http\Requests\BulkRestorePortfoliosRequest;
use Modules\Portfolios\Http\Requests\StorePortfolioRequest;
use Modules\Portfolios\Http\Requests\UpdatePortfolioRequest;
use Modules\Portfolios\Models\Portfolio;
use Modules\Portfolios\Models\ProjectType;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Domain\Ports\StoragePort;

/** Sanctum JSON surface of portfolios. Same rules, data and permissions as the web. */
final readonly class PortfolioController
{
    public function __construct(private StoragePort $storage) {}

    #[Parameter('query', 'search', type: 'string', description: 'Every word must match the title or description.')]
    #[Parameter('query', 'status', type: 'string', description: 'One of: active, inactive.')]
    #[Parameter('query', 'project_type', type: 'string', format: 'uuid', description: 'Project type UUID.')]
    #[Parameter('query', 'created_from', type: 'string', format: 'date', description: 'First day created, inclusive (Y-m-d).')]
    #[Parameter('query', 'created_to', type: 'string', format: 'date', description: 'Last day created, inclusive (Y-m-d); not before created_from.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'title', description: 'One of: title, status, created_at, updated_at; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = PortfolioFilterData::forTableQuery($request->query());

        $page = Portfolio::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(PortfolioCollectionData::fromPaginator($page, $this->storage));
    }

    /**
     * Active project types a portfolio can be filed under.
     *
     * @response list<SelectOptionData>
     */
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    public function projectTypes(): JsonResponse
    {
        return response()->json(ProjectType::options());
    }

    /**
     * Send `multipart/form-data` to attach images (`images[]`, at most 20); send
     * JSON when there are none.
     */
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StorePortfolioRequest $request, SavePortfolioAction $save): JsonResponse
    {
        $portfolio = $save->execute(
            $request->portfolioInput(),
            $this->actorId($request),
            images: $request->uploadedImages(),
        );

        return response()->json($this->detail($portfolio->uuid), 201);
    }

    #[PathParameter('uuid', description: 'Portfolio UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(string $uuid): JsonResponse
    {
        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Portfolio UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdatePortfolioRequest $request, SavePortfolioAction $save, string $uuid): JsonResponse
    {
        $save->execute($request->validated(), $this->actorId($request), $uuid);

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Portfolio UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function destroy(string $uuid): Response
    {
        if (Portfolio::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Portfolio UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'The project type is deleted', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function restore(RestorePortfoliosAction $restore, string $uuid): JsonResponse
    {
        if ($restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeletePortfoliosRequest $request): JsonResponse
    {
        $affected = Portfolio::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, or a project type is deleted', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestorePortfoliosRequest $request, RestorePortfoliosAction $restore): JsonResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** Deleted records are readable, so a client can offer to restore them. */
    private function detail(string $uuid): PortfolioDetailData
    {
        return PortfolioDetailData::fromModel(Portfolio::query()
            ->withDetailRelations()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail(), $this->storage);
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
