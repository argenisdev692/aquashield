<?php

declare(strict_types=1);

namespace Modules\MortgageCompanies\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\MortgageCompanies\Data\MortgageCompanyCollectionData;
use Modules\MortgageCompanies\Data\MortgageCompanyDetailData;
use Modules\MortgageCompanies\Data\MortgageCompanyFilterData;
use Modules\MortgageCompanies\Http\Requests\BulkDeleteMortgageCompaniesRequest;
use Modules\MortgageCompanies\Http\Requests\BulkRestoreMortgageCompaniesRequest;
use Modules\MortgageCompanies\Http\Requests\StoreMortgageCompanyRequest;
use Modules\MortgageCompanies\Http\Requests\UpdateMortgageCompanyRequest;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Sanctum JSON surface of the mortgage company catalogue. Same rules, data and permissions as the web. */
final readonly class MortgageCompanyController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match a searchable column.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'mortgage_company_name', description: 'One of: mortgage_company_name, email, verified_at, created_at, updated_at; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = MortgageCompanyFilterData::forTableQuery($request->query());

        $page = MortgageCompany::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(MortgageCompanyCollectionData::fromPaginator($page));
    }

    /** Is this name or phone already used? Only a taken name blocks a save. */
    #[Parameter('query', 'field', type: 'string', description: 'name or phone.')]
    #[Parameter('query', 'value', type: 'string')]
    #[Parameter('query', 'ignore_uuid', type: 'string', description: 'The record being edited.')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(MortgageCompany::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreMortgageCompanyRequest $request): JsonResponse
    {
        $mortgageCompany = new MortgageCompany;
        $actor = $request->user();
        // Server-owned: never mass assignable, never read from the payload.
        $mortgageCompany->user_id = $actor instanceof User ? (int) $actor->id : null;
        $mortgageCompany->saveUnique($request->validated());

        return response()->json($this->detail($mortgageCompany->uuid), 201);
    }

    #[PathParameter('uuid', description: 'Mortgage company UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(string $uuid): JsonResponse
    {
        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Mortgage company UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateMortgageCompanyRequest $request, string $uuid): JsonResponse
    {
        MortgageCompany::query()->where('uuid', $uuid)->firstOrFail()->saveUnique($request->validated());

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Mortgage company UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function destroy(string $uuid): Response
    {
        if (MortgageCompany::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Mortgage company UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function restore(string $uuid): JsonResponse
    {
        if (MortgageCompany::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteMortgageCompaniesRequest $request): JsonResponse
    {
        $affected = MortgageCompany::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreMortgageCompaniesRequest $request): JsonResponse
    {
        $affected = MortgageCompany::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** Deleted records are readable, so a client can offer to restore them. */
    private function detail(string $uuid): MortgageCompanyDetailData
    {
        return MortgageCompanyDetailData::fromModel(MortgageCompany::query()
            ->withListRelations()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail());
    }
}
