<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response as InertiaResponse;
use Modules\Customers\Actions\DeleteCustomersAction;
use Modules\Customers\Actions\RestoreCustomersAction;
use Modules\Customers\Actions\SaveCustomerAction;
use Modules\Customers\Data\CustomerCollectionData;
use Modules\Customers\Data\CustomerData;
use Modules\Customers\Data\CustomerDetailData;
use Modules\Customers\Data\CustomerFilterData;
use Modules\Customers\Http\Requests\BulkDeleteCustomersRequest;
use Modules\Customers\Http\Requests\BulkRestoreCustomersRequest;
use Modules\Customers\Http\Requests\StoreCustomerRequest;
use Modules\Customers\Http\Requests\UpdateCustomerRequest;
use Modules\Customers\Models\Customer;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Domain\Enums\Permission;

final readonly class CustomerController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = CustomerFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = Customer::query()
            ->matching($filters)
            ->withPropertiesCount()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('Customers/Index', [
            'customers' => CustomerCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateCustomer->value),
            'canView' => $actor->can(Permission::ViewCustomer->value),
            'canUpdate' => $actor->can(Permission::UpdateCustomer->value),
            'canDelete' => $actor->can(Permission::DeleteCustomer->value),
            'canRestore' => $actor->can(Permission::RestoreCustomer->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteCustomer->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreCustomer->value),
            'canExport' => $actor->can(Permission::ExportCustomer->value),
        ]);
    }

    public function create(): InertiaResponse
    {
        return inertia('Customers/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $actor = $this->actor($request);
        $viewsProperties = $actor->can(Permission::ViewProperty->value);
        $customer = $this->detail($uuid, $viewsProperties);
        $deleted = $customer->deleted_at !== null;

        return inertia('Customers/Show', [
            'customer' => CustomerDetailData::fromModel($customer, $viewsProperties),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateCustomer->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteCustomer->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreCustomer->value),
            'canCreateProperty' => ! $deleted && $actor->can(Permission::CreateProperty->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $customer = Customer::query()->where('uuid', $uuid)->firstOrFail();

        // The form edits the record only, so the addresses are not sent with it.
        return inertia('Customers/Edit', ['customer' => CustomerData::fromModel($customer)]);
    }

    /**
     * Typing in a customer picker fires this. Only `VIEW_ANY_CUSTOMER` sees and
     * searches e-mail and phones; a property editor gets names.
     */
    public function options(Request $request): JsonResponse
    {
        $term = $request->query('search');

        return response()->json(Customer::options(
            is_string($term) ? mb_substr($term, 0, 150) : null,
            withContact: $this->actor($request)->can(Permission::ViewAnyCustomer->value),
        ));
    }

    public function store(StoreCustomerRequest $request, SaveCustomerAction $save): RedirectResponse|JsonResponse
    {
        $customer = $save->execute($request->validated(), actorId: $this->actor($request)->id);

        // The property screens' picker adds a person without leaving the form.
        if ($request->wantsJson()) {
            return response()->json(new SelectOptionData($customer->uuid, $customer->fullName()), 201);
        }

        return to_route('customers.show', ['uuid' => $customer->uuid])->with('status', 'Customer created.');
    }

    public function update(UpdateCustomerRequest $request, SaveCustomerAction $save, string $uuid): RedirectResponse
    {
        $customer = $save->execute($request->safe()->except('updated_at'), $uuid, seenUpdatedAt: $request->validated('updated_at'));

        return to_route('customers.show', ['uuid' => $customer->uuid])->with('status', 'Customer updated.');
    }

    public function destroy(DeleteCustomersAction $delete, string $uuid): RedirectResponse
    {
        if ($delete->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Customer deleted.');
    }

    public function restore(RestoreCustomersAction $restore, string $uuid): RedirectResponse
    {
        if ($restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Customer restored.');
    }

    public function bulkDelete(BulkDeleteCustomersRequest $request, DeleteCustomersAction $delete): RedirectResponse
    {
        $affected = $delete->execute(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestoreCustomersRequest $request, RestoreCustomersAction $restore): RedirectResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'restored'));
    }

    private function detail(string $uuid, bool $withProperties): Customer
    {
        $query = Customer::query()->withoutGlobalScope(SoftDeletingScope::class)->where('uuid', $uuid);

        if ($withProperties) {
            $query->withProperties();
        }

        return $query->firstOrFail();
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }

    private function summary(int $affected, string $verb): string
    {
        return $affected.' '.($affected === 1 ? 'customer' : 'customers').' '.$verb.'.';
    }
}
