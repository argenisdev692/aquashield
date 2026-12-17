<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response as InertiaResponse;
use Modules\Customers\Actions\LinkCustomerToPropertyAction;
use Modules\Customers\Actions\RestorePropertiesAction;
use Modules\Customers\Actions\SavePropertyAction;
use Modules\Customers\Actions\UnlinkCustomerFromPropertyAction;
use Modules\Customers\Data\PropertyCollectionData;
use Modules\Customers\Data\PropertyData;
use Modules\Customers\Data\PropertyDetailData;
use Modules\Customers\Data\PropertyFilterData;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Http\Requests\BulkDeletePropertiesRequest;
use Modules\Customers\Http\Requests\BulkRestorePropertiesRequest;
use Modules\Customers\Http\Requests\LinkCustomerRequest;
use Modules\Customers\Http\Requests\StorePropertyRequest;
use Modules\Customers\Http\Requests\UpdatePropertyRequest;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\Property;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Domain\Enums\Permission;

final readonly class PropertyController
{
    public function index(Request $request): InertiaResponse
    {
        $filters = PropertyFilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = Property::query()
            ->matching($filters)
            ->withCustomersCount()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('Properties/Index', [
            'properties' => PropertyCollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => $actor->can(Permission::CreateProperty->value),
            'canView' => $actor->can(Permission::ViewProperty->value),
            'canUpdate' => $actor->can(Permission::UpdateProperty->value),
            'canDelete' => $actor->can(Permission::DeleteProperty->value),
            'canRestore' => $actor->can(Permission::RestoreProperty->value),
            'canBulkDelete' => $actor->can(Permission::BulkDeleteProperty->value),
            'canBulkRestore' => $actor->can(Permission::BulkRestoreProperty->value),
            'canExport' => $actor->can(Permission::ExportProperty->value),
        ]);
    }

    /**
     * `?customer=<uuid>` starts the form from a customer's file: that person is
     * pre-filled as the first owner, by name only (what the picker would show a
     * user who can create a property).
     */
    public function create(Request $request): InertiaResponse
    {
        return inertia('Properties/Create', [
            'roles' => PropertyRole::options(),
            'initialCustomer' => $this->initialCustomer($request->query('customer')),
            // Browser key, restricted by HTTP referrer in Google Cloud. Public by design.
            'googleMapsApiKey' => (string) config('services.google.maps_key', ''),
        ]);
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $property = $this->detail($uuid);
        $actor = $this->actor($request);
        $deleted = $property->deleted_at !== null;

        return inertia('Properties/Show', [
            'property' => PropertyDetailData::fromModel($property),
            'roles' => PropertyRole::options(),
            'canUpdate' => ! $deleted && $actor->can(Permission::UpdateProperty->value),
            'canDelete' => ! $deleted && $actor->can(Permission::DeleteProperty->value),
            'canRestore' => $deleted && $actor->can(Permission::RestoreProperty->value),
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $property = Property::query()->where('uuid', $uuid)->firstOrFail();

        return inertia('Properties/Edit', [
            // The form edits the address only, so the people are not sent with it.
            'property' => PropertyData::fromModel($property),
            'roles' => PropertyRole::options(),
            'googleMapsApiKey' => (string) config('services.google.maps_key', ''),
        ]);
    }

    public function store(StorePropertyRequest $request, SavePropertyAction $save): RedirectResponse
    {
        $property = $save->execute(
            $request->safe()->except('customers'),
            customers: $request->validated('customers'),
            actorId: $this->actor($request)->id,
        );

        return to_route('properties.show', ['uuid' => $property->uuid])->with('status', 'Property created.');
    }

    public function update(UpdatePropertyRequest $request, SavePropertyAction $save, string $uuid): RedirectResponse
    {
        $property = $save->execute($request->safe()->except('updated_at'), $uuid, seenUpdatedAt: $request->validated('updated_at'));

        return to_route('properties.show', ['uuid' => $property->uuid])->with('status', 'Property updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (Property::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Property deleted.');
    }

    public function restore(RestorePropertiesAction $restore, string $uuid): RedirectResponse
    {
        if ($restore->execute([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', 'Property restored.');
    }

    public function bulkDelete(BulkDeletePropertiesRequest $request): RedirectResponse
    {
        $affected = Property::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestorePropertiesRequest $request, RestorePropertiesAction $restore): RedirectResponse
    {
        $affected = $restore->execute(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'restored'));
    }

    /** Puts the customer on the property, or changes the role it holds there. */
    public function link(
        LinkCustomerRequest $request,
        LinkCustomerToPropertyAction $link,
        string $uuid,
        string $customerUuid,
    ): RedirectResponse {
        $link->execute($uuid, $customerUuid, PropertyRole::from($request->validated('role')));

        return back()->with('status', 'Customer linked.');
    }

    public function unlink(UnlinkCustomerFromPropertyAction $unlink, string $uuid, string $customerUuid): RedirectResponse
    {
        $unlink->execute($uuid, $customerUuid);

        return back()->with('status', 'Customer removed from the property.');
    }

    private function detail(string $uuid): Property
    {
        return Property::query()
            ->withCustomers()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /** An active customer by uuid, as a picker option; anything else starts the form empty. */
    private function initialCustomer(mixed $uuid): ?SelectOptionData
    {
        if (! is_string($uuid) || ! Str::isUuid($uuid)) {
            return null;
        }

        $customer = Customer::query()->where('uuid', $uuid)->first(['uuid', 'first_name', 'last_name']);

        return $customer === null ? null : new SelectOptionData($customer->uuid, $customer->fullName());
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
        return $affected.' '.($affected === 1 ? 'property' : 'properties').' '.$verb.'.';
    }
}
