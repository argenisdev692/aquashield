<?php

declare(strict_types=1);

namespace Modules\Estimates\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Estimates\Actions\CreateEstimateAction;
use Modules\Estimates\Actions\DeleteEstimateAction;
use Modules\Estimates\Actions\UpdateEstimateAction;
use Modules\Estimates\Data\EstimateCollectionData;
use Modules\Estimates\Data\EstimateDetailData;
use Modules\Estimates\Data\EstimateFilterData;
use Modules\Estimates\Http\Requests\BulkDeleteEstimatesRequest;
use Modules\Estimates\Http\Requests\BulkRestoreEstimatesRequest;
use Modules\Estimates\Http\Requests\StoreEstimateRequest;
use Modules\Estimates\Http\Requests\UpdateEstimateRequest;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Support\EstimateAccess;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;

/**
 * Estimates. Without `MANAGE_ALL_CLAIM` a caller reaches only the estimates of
 * the claims they referred.
 */
final readonly class EstimateController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match a claim number, the claimant name or the property address.')]
    #[Parameter('query', 'status', type: 'string', description: 'draft, sent, approved or rejected.')]
    #[Parameter('query', 'type', type: 'string', description: 'mitigation or reconstruction.')]
    #[Parameter('query', 'claim', type: 'string', format: 'uuid')]
    #[Parameter('query', 'created_from', type: 'string', format: 'date', description: 'First day in `timezone`, inclusive.')]
    #[Parameter('query', 'created_to', type: 'string', format: 'date', description: 'Last day in `timezone`, inclusive.')]
    #[Parameter('query', 'timezone', type: 'string', description: 'IANA zone of the created dates; UTC when omitted.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: '-created_at', description: 'One of: created_at, updated_at, total; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): EstimateCollectionData
    {
        $filters = EstimateFilterData::forTableQuery($request->query());

        return EstimateCollectionData::fromPaginator(Estimate::query()
            ->visibleTo($this->actor($request))
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page));
    }

    #[OpenApiResponse(403, 'Missing the permission, or a claim that is not yours', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'No such claim', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreEstimateRequest $request, CreateEstimateAction $create): JsonResponse
    {
        $estimate = $create->execute($this->actor($request), $request->validated());

        return response()->json($this->detail($estimate->id), 201);
    }

    #[PathParameter('uuid', description: 'Estimate UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(Request $request, EstimateAccess $access, string $uuid): EstimateDetailData
    {
        return $this->detail($access->find($this->actor($request), $uuid, withTrashed: true)->id);
    }

    #[PathParameter('uuid', description: 'Estimate UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, not a draft, or changed since it was read', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateEstimateRequest $request, UpdateEstimateAction $update, string $uuid): EstimateDetailData
    {
        return $this->detail($update->execute($this->actor($request), $uuid, $request->validated())->id);
    }

    #[PathParameter('uuid', description: 'Estimate UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Only a draft or rejected estimate can be deleted', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function destroy(Request $request, DeleteEstimateAction $delete, string $uuid): Response
    {
        $delete->execute($this->actor($request), $uuid);

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Estimate UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found, or not deleted', type: 'array{message: string}')]
    public function restore(Request $request, EstimateAccess $access, string $uuid): JsonResponse
    {
        $actor = $this->actor($request);
        $id = $access->find($actor, $uuid, withTrashed: true)->id;

        abort_if(Estimate::query()->visibleTo($actor)->restoreEach([$uuid]) === 0, 404);

        return response()->json($this->detail($id));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteEstimatesRequest $request): JsonResponse
    {
        // Sent and approved estimates are skipped, like ids out of reach.
        return response()->json(new CatalogBulkResultData(Estimate::query()
            ->visibleTo($this->actor($request))
            ->deletable()
            ->deleteEach(BulkUuidsData::from($request->validated())->uuids)));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreEstimatesRequest $request): JsonResponse
    {
        return response()->json(new CatalogBulkResultData(Estimate::query()
            ->visibleTo($this->actor($request))
            ->restoreEach(BulkUuidsData::from($request->validated())->uuids)));
    }

    private function detail(int $id): EstimateDetailData
    {
        return EstimateDetailData::fromModel(Estimate::query()->withTrashed()->withDetailRelations()->findOrFail($id));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }
}
