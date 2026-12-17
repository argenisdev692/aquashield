<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Controllers\Api;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Customers\Actions\LinkCustomerToPropertyAction;
use Modules\Customers\Actions\RestorePropertiesAction;
use Modules\Customers\Actions\SavePropertyAction;
use Modules\Customers\Actions\UnlinkCustomerFromPropertyAction;
use Modules\Customers\Data\PropertyCollectionData;
use Modules\Customers\Data\PropertyDetailData;
use Modules\Customers\Data\PropertyFilterData;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Http\Requests\BulkDeletePropertiesRequest;
use Modules\Customers\Http\Requests\BulkRestorePropertiesRequest;
use Modules\Customers\Http\Requests\LinkCustomerRequest;
use Modules\Customers\Http\Requests\StorePropertyRequest;
use Modules\Customers\Http\Requests\UpdatePropertyRequest;
use Modules\Customers\Models\Property;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;

/** Sanctum JSON surface of properties. Same rules, data and permissions as the web. */
final readonly class PropertyController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match the address, unit, city, state or ZIP code.')]
    #[Parameter('query', 'state', type: 'string', description: 'Exact state, ignoring case.')]
    #[Parameter('query', 'country', type: 'string', description: 'ISO 3166-1 alpha-2 code.')]
    #[Parameter('query', 'customer', type: 'string', format: 'uuid', description: 'Only properties this customer is linked to.')]
    #[Parameter('query', 'created_from', type: 'string', format: 'date', description: 'First day in `timezone`, inclusive.')]
    #[Parameter('query', 'created_to', type: 'string', format: 'date', description: 'Last day in `timezone`, inclusive; not before created_from.')]
    #[Parameter('query', 'timezone', type: 'string', description: 'IANA zone of the two dates; UTC when omitted.', example: 'America/Chicago')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'address', description: 'One of: address, city, state, zip_code, created_at, updated_at; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = PropertyFilterData::forTableQuery($request->query());

        $page = Property::query()
            ->matching($filters)
            ->withCustomersCount()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(PropertyCollectionData::fromPaginator($page));
    }

    /**
     * Creates the property together with the people on it. At least one of them
     * must be an `owner`.
     */
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, no owner, or the address is already registered', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StorePropertyRequest $request, SavePropertyAction $save): JsonResponse
    {
        $actor = $request->user();
        $property = $save->execute(
            $request->safe()->except('customers'),
            customers: $request->validated('customers'),
            actorId: $actor instanceof User ? $actor->id : null,
        );

        return response()->json($this->detail($property->uuid), 201);
    }

    #[PathParameter('uuid', description: 'Property UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(string $uuid): JsonResponse
    {
        return response()->json($this->detail($uuid));
    }

    /** Changes the address fields. Who is on the property changes through the customer endpoints. */
    #[PathParameter('uuid', description: 'Property UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, or the address is already registered', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdatePropertyRequest $request, SavePropertyAction $save, string $uuid): JsonResponse
    {
        $save->execute($request->safe()->except('updated_at'), $uuid, seenUpdatedAt: $request->validated('updated_at'));

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Property UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function destroy(string $uuid): Response
    {
        if (Property::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Property UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'It has no active owner, or its address was taken', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function restore(RestorePropertiesAction $restore, string $uuid): JsonResponse
    {
        if ($restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeletePropertiesRequest $request): JsonResponse
    {
        $affected = Property::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, a property has no active owner, or an address was taken', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestorePropertiesRequest $request, RestorePropertiesAction $restore): JsonResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** Puts the customer on the property, or changes the role it already holds there. */
    #[PathParameter('uuid', description: 'Property UUID.', type: 'string', format: 'uuid')]
    #[PathParameter('customerUuid', description: 'Customer UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Property or customer not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Invalid role, or it would leave the property without an owner', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function link(
        LinkCustomerRequest $request,
        LinkCustomerToPropertyAction $link,
        string $uuid,
        string $customerUuid,
    ): JsonResponse {
        $link->execute($uuid, $customerUuid, PropertyRole::from($request->validated('role')));

        return response()->json($this->detail($uuid));
    }

    #[PathParameter('uuid', description: 'Property UUID.', type: 'string', format: 'uuid')]
    #[PathParameter('customerUuid', description: 'Customer UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Property, or the customer is not on it', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'It would leave the property without an owner', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function unlink(UnlinkCustomerFromPropertyAction $unlink, string $uuid, string $customerUuid): Response
    {
        $unlink->execute($uuid, $customerUuid);

        return response()->noContent();
    }

    /** Deleted records are readable, so a client can offer to restore them. */
    private function detail(string $uuid): PropertyDetailData
    {
        return PropertyDetailData::fromModel(Property::query()
            ->withCustomers()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail());
    }
}
