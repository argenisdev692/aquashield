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
use Modules\Customers\Actions\DeleteCustomersAction;
use Modules\Customers\Actions\RestoreCustomersAction;
use Modules\Customers\Actions\SaveCustomerAction;
use Modules\Customers\Data\CustomerCollectionData;
use Modules\Customers\Data\CustomerDetailData;
use Modules\Customers\Data\CustomerFilterData;
use Modules\Customers\Http\Requests\BulkDeleteCustomersRequest;
use Modules\Customers\Http\Requests\BulkRestoreCustomersRequest;
use Modules\Customers\Http\Requests\StoreCustomerRequest;
use Modules\Customers\Http\Requests\UpdateCustomerRequest;
use Modules\Customers\Models\Customer;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\CatalogBulkResultData;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Domain\Enums\Permission;

/** Sanctum JSON surface of customers. Same rules, data and permissions as the web. */
final readonly class CustomerController
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match a name, the e-mail or the occupation; a word made only of digits and phone punctuation also matches a phone number, in any digit run.')]
    #[Parameter('query', 'created_from', type: 'string', format: 'date', description: 'First day in `timezone`, inclusive.')]
    #[Parameter('query', 'created_to', type: 'string', format: 'date', description: 'Last day in `timezone`, inclusive; not before created_from.')]
    #[Parameter('query', 'timezone', type: 'string', description: 'IANA zone of the two dates; UTC when omitted.', example: 'America/Chicago')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: 'last_name', description: 'One of: last_name, first_name, email, created_at, updated_at; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function index(Request $request): JsonResponse
    {
        $filters = CustomerFilterData::forTableQuery($request->query());

        $page = Customer::query()
            ->matching($filters)
            ->withPropertiesCount()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(CustomerCollectionData::fromPaginator($page));
    }

    /**
     * Up to 20 active customers matching the typed term, for a picker. With
     * `VIEW_ANY_CUSTOMER` the label carries the e-mail and the search reads
     * e-mail and phones; with only a property permission the label is the name
     * and the search reads names.
     *
     * @response list<SelectOptionData>
     */
    #[Parameter('query', 'search', type: 'string')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    public function options(Request $request): JsonResponse
    {
        $term = $request->query('search');

        return response()->json(Customer::options(
            is_string($term) ? mb_substr($term, 0, 150) : null,
            withContact: $request->user()?->can(Permission::ViewAnyCustomer->value) ?? false,
        ));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function store(StoreCustomerRequest $request, SaveCustomerAction $save): JsonResponse
    {
        $actor = $request->user();
        $customer = $save->execute($request->validated(), actorId: $actor instanceof User ? $actor->id : null);

        return response()->json($this->detail($request, $customer->uuid), 201);
    }

    #[PathParameter('uuid', description: 'Customer UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        return response()->json($this->detail($request, $uuid));
    }

    #[PathParameter('uuid', description: 'Customer UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function update(UpdateCustomerRequest $request, SaveCustomerAction $save, string $uuid): JsonResponse
    {
        $save->execute($request->safe()->except('updated_at'), $uuid, seenUpdatedAt: $request->validated('updated_at'));

        return response()->json($this->detail($request, $uuid));
    }

    #[PathParameter('uuid', description: 'Customer UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'The customer is the last owner of a property', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function destroy(DeleteCustomersAction $delete, string $uuid): Response
    {
        if ($delete->execute([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    #[PathParameter('uuid', description: 'Customer UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'The e-mail is taken by another customer', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function restore(Request $request, RestoreCustomersAction $restore, string $uuid): JsonResponse
    {
        if ($restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($request, $uuid));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, or a customer is the last owner of a property', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkDelete(BulkDeleteCustomersRequest $request, DeleteCustomersAction $delete): JsonResponse
    {
        $affected = $delete->execute(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(422, 'Validation error, or an e-mail is taken by another customer', type: 'array{message: string, errors: array<string, list<string>>}')]
    public function bulkRestore(BulkRestoreCustomersRequest $request, RestoreCustomersAction $restore): JsonResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /**
     * Deleted records are readable, so a client can offer to restore them. The
     * property addresses need `VIEW_PROPERTY`, as on the web screen.
     */
    private function detail(Request $request, string $uuid): CustomerDetailData
    {
        $viewsProperties = $request->user()?->can(Permission::ViewProperty->value) ?? false;
        $query = Customer::query()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid);

        if ($viewsProperties) {
            $query->withProperties();
        }

        return CustomerDetailData::fromModel($query->firstOrFail(), $viewsProperties);
    }
}
