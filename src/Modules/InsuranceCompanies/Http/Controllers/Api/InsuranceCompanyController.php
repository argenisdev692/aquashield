<?php

declare(strict_types=1);

namespace Modules\InsuranceCompanies\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\InsuranceCompanies\Data\InsuranceCompanyCollectionData;
use Modules\InsuranceCompanies\Data\InsuranceCompanyDetailData;
use Modules\InsuranceCompanies\Data\InsuranceCompanyFilterData;
use Modules\InsuranceCompanies\Http\Requests\BulkDeleteInsuranceCompaniesRequest;
use Modules\InsuranceCompanies\Http\Requests\BulkRestoreInsuranceCompaniesRequest;
use Modules\InsuranceCompanies\Http\Requests\StoreInsuranceCompanyRequest;
use Modules\InsuranceCompanies\Http\Requests\UpdateInsuranceCompanyRequest;
use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;
use Shared\Infrastructure\Http\Requests\CatalogAvailabilityRequest;

/** Sanctum JSON surface of the insurance company catalogue. Same rules, data and permissions as the web. */
final readonly class InsuranceCompanyController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match a searchable column.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'insurance_company_name', description: 'One of: insurance_company_name, email, created_at, updated_at; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = InsuranceCompanyFilterData::forTableQuery($request->query());

        $page = InsuranceCompany::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(InsuranceCompanyCollectionData::fromPaginator($page));
    }

    /** Is this name or phone already used? Only a taken name blocks a save. */
    #[Parameter('query', 'field', type: 'string', description: 'name or phone.')]
    #[Parameter('query', 'value', type: 'string')]
    #[Parameter('query', 'ignore_uuid', type: 'string', description: 'The record being edited.')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(InsuranceCompany::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreInsuranceCompanyRequest $request): JsonResponse
    {
        $insuranceCompany = new InsuranceCompany;
        $actor = $request->user();
        // Server-owned: never mass assignable, never read from the payload.
        $insuranceCompany->user_id = $actor instanceof User ? (int) $actor->id : null;
        $insuranceCompany->saveUnique($request->validated());

        return response()->json($this->detail($insuranceCompany->uuid), 201);
    }

    #[PathParameter('uuid', description: 'Insurance company UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(string $uuid): JsonResponse
    {
        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Insurance company UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateInsuranceCompanyRequest $request, string $uuid): JsonResponse
    {
        InsuranceCompany::query()->where('uuid', $uuid)->firstOrFail()->saveUnique($request->validated());

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Insurance company UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function destroy(string $uuid): Response
    {
        if (InsuranceCompany::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Insurance company UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function restore(string $uuid): JsonResponse
    {
        if (InsuranceCompany::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteInsuranceCompaniesRequest $request): JsonResponse
    {
        $affected = InsuranceCompany::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreInsuranceCompaniesRequest $request): JsonResponse
    {
        $affected = InsuranceCompany::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** Deleted records are readable, so a client can offer to restore them. */
    private function detail(string $uuid): InsuranceCompanyDetailData
    {
        return InsuranceCompanyDetailData::fromModel(InsuranceCompany::query()
            ->withListRelations()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail());
    }
}
