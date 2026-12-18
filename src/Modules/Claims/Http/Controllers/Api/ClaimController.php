<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Claims\Actions\RestoreClaimsAction;
use Modules\Claims\Actions\SaveClaimAction;
use Modules\Claims\Data\ClaimCollectionData;
use Modules\Claims\Data\ClaimDetailData;
use Modules\Claims\Data\ClaimFilterData;
use Modules\Claims\Http\Requests\BulkDeleteClaimsRequest;
use Modules\Claims\Http\Requests\BulkRestoreClaimsRequest;
use Modules\Claims\Http\Requests\StoreClaimRequest;
use Modules\Claims\Http\Requests\UpdateClaimRequest;
use Modules\Claims\Models\Claim;
use Modules\Claims\Support\ClaimAccess;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;

/**
 * Sanctum JSON surface of claims. Same rules, data, permissions and row scope as
 * the web: without `MANAGE_ALL_CLAIM` a caller reaches only their own claims.
 */
final readonly class ClaimController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match a claim number, the claimant name or the property address.')]
    #[Parameter('query', 'claim_status', type: 'string', format: 'uuid')]
    #[Parameter('query', 'type_damage', type: 'string', format: 'uuid')]
    #[Parameter('query', 'insurance_company', type: 'string', format: 'uuid')]
    #[Parameter('query', 'date_of_loss_from', type: 'string', format: 'date')]
    #[Parameter('query', 'date_of_loss_to', type: 'string', format: 'date')]
    #[Parameter('query', 'created_from', type: 'string', format: 'date', description: 'First day in `timezone`, inclusive.')]
    #[Parameter('query', 'created_to', type: 'string', format: 'date', description: 'Last day in `timezone`, inclusive.')]
    #[Parameter('query', 'timezone', type: 'string', description: 'IANA zone of the created dates; UTC when omitted.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: '-created_at', description: 'One of: created_at, updated_at, date_of_loss, claim_internal_id; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = ClaimFilterData::forTableQuery($request->query());

        $page = Claim::query()
            ->visibleTo($this->actor($request))
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(ClaimCollectionData::fromPaginator($page));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreClaimRequest $request, SaveClaimAction $save): JsonResponse
    {
        $claim = $save->execute($request->validated(), $this->actor($request));

        return response()->json($this->detail($claim->id), 201);
    }

    #[PathParameter('uuid', description: 'Claim UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        return response()->json($this->detail(ClaimAccess::find($this->actor($request), $uuid, withTrashed: true)->id));
    }

    #[PathParameter('uuid', description: 'Claim UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateClaimRequest $request, SaveClaimAction $save, string $uuid): JsonResponse
    {
        $claim = $save->execute(
            $request->safe()->except('updated_at'),
            $this->actor($request),
            $uuid,
            $request->validated('updated_at'),
        );

        return response()->json($this->detail($claim->id));
    }

    #[PathParameter('uuid', description: 'Claim UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function destroy(Request $request, string $uuid): Response
    {
        $actor = $this->actor($request);
        ClaimAccess::find($actor, $uuid);

        if (Claim::query()->visibleTo($actor)->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Claim UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'The property or the customer of the claim is deleted', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function restore(Request $request, RestoreClaimsAction $restore, string $uuid): JsonResponse
    {
        $actor = $this->actor($request);
        $claim = ClaimAccess::find($actor, $uuid, withTrashed: true);

        if ($restore->execute([$uuid], $actor) === 0) {
            abort(404);
        }

        return response()->json($this->detail($claim->id));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteClaimsRequest $request): JsonResponse
    {
        $affected = Claim::query()
            ->visibleTo($this->actor($request))
            ->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, or a property or customer is deleted', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreClaimsRequest $request, RestoreClaimsAction $restore): JsonResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids, $this->actor($request));

        return response()->json(new CatalogBulkResultData($affected));
    }

    private function detail(int $id): ClaimDetailData
    {
        return ClaimDetailData::fromModel(Claim::query()->withTrashed()->withDetailRelations()->findOrFail($id));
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
