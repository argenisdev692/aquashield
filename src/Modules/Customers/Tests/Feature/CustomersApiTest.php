<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function customersApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => preg_match('/_(CUSTOMER|PROPERTY)$/', $permission->value) === 1,
    ));
}

/** @param list<PermissionName>|null $permissions null grants every customer and property permission */
function customersApiUser(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? customersApiPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

dataset('customers api routes', [
    'customers index' => ['GET', '/api/customers', PermissionName::ViewAnyCustomer],
    'customers store' => ['POST', '/api/customers', PermissionName::CreateCustomer],
    'customers export' => ['GET', '/api/customers/export/csv', PermissionName::ExportCustomer],
    'customers bulk delete' => ['POST', '/api/customers/bulk-delete', PermissionName::BulkDeleteCustomer],
    'customers bulk restore' => ['POST', '/api/customers/bulk-restore', PermissionName::BulkRestoreCustomer],
    'customers show' => ['GET', '/api/customers/{customer}', PermissionName::ViewCustomer],
    'customers update' => ['PATCH', '/api/customers/{customer}', PermissionName::UpdateCustomer],
    'customers destroy' => ['DELETE', '/api/customers/{customer}', PermissionName::DeleteCustomer],
    'customers restore' => ['POST', '/api/customers/{customer}/restore', PermissionName::RestoreCustomer],
    'properties index' => ['GET', '/api/properties', PermissionName::ViewAnyProperty],
    'properties store' => ['POST', '/api/properties', PermissionName::CreateProperty],
    'properties export' => ['GET', '/api/properties/export/csv', PermissionName::ExportProperty],
    'properties bulk delete' => ['POST', '/api/properties/bulk-delete', PermissionName::BulkDeleteProperty],
    'properties bulk restore' => ['POST', '/api/properties/bulk-restore', PermissionName::BulkRestoreProperty],
    'properties show' => ['GET', '/api/properties/{property}', PermissionName::ViewProperty],
    'properties update' => ['PATCH', '/api/properties/{property}', PermissionName::UpdateProperty],
    'properties destroy' => ['DELETE', '/api/properties/{property}', PermissionName::DeleteProperty],
    'properties restore' => ['POST', '/api/properties/{property}/restore', PermissionName::RestoreProperty],
    'properties link' => ['PUT', '/api/properties/{property}/customers/{customer}', PermissionName::UpdateProperty],
    'properties unlink' => ['DELETE', '/api/properties/{property}/customers/{customer}', PermissionName::UpdateProperty],
]);

/** @return array{0: Property, 1: Customer} */
function customersApiFixture(): array
{
    $property = Property::factory()->create();
    $owner = Customer::factory()->create();
    CustomerProperty::link($owner->id, $property->id, PropertyRole::Owner);

    return [$property, $owner];
}

it('rejects unauthenticated calls with 401', function (string $method, string $uri): void {
    [$property, $customer] = customersApiFixture();

    $this->json($method, str_replace(['{property}', '{customer}'], [$property->uuid, $customer->uuid], $uri))
        ->assertUnauthorized();
})->with('customers api routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    [$property, $customer] = customersApiFixture();
    Sanctum::actingAs(customersApiUser(array_values(array_filter(
        customersApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));

    $this->json($method, str_replace(['{property}', '{customer}'], [$property->uuid, $customer->uuid], $uri), [
        'uuids' => [$customer->uuid],
        'role' => 'co-owner',
    ])->assertForbidden();

    expect(Customer::query()->count())->toBe(1)->and(Property::query()->count())->toBe(1);
})->with('customers api routes');

it('creates, shows, patches, deletes and restores a customer', function (): void {
    Sanctum::actingAs(customersApiUser());

    $uuid = $this->postJson('/api/customers', ['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'Ana@Example.com', 'cell_phone' => '713 555 0101'])
        ->assertCreated()
        ->assertJsonPath('data.email', 'ana@example.com')
        ->assertJsonPath('data.cell_phone', '+17135550101')
        ->assertJsonPath('properties', [])
        ->json('data.uuid');

    $this->getJson("/api/customers/{$uuid}")->assertOk()->assertJsonMissingPath('data.id');
    $this->patchJson("/api/customers/{$uuid}", ['occupation' => 'Pilot'])->assertOk()->assertJsonPath('data.occupation', 'Pilot');
    $this->deleteJson("/api/customers/{$uuid}")->assertNoContent();
    $this->getJson("/api/customers/{$uuid}")->assertOk()->assertJsonPath('data.deleted_at', fn (?string $at): bool => $at !== null);
    $this->postJson("/api/customers/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
});

it('rejects invalid customer input with 422 and a duplicate e-mail with 422', function (): void {
    Sanctum::actingAs(customersApiUser());
    Customer::factory()->create(['email' => 'taken@example.com']);

    $this->postJson('/api/customers', [])->assertUnprocessable()->assertJsonValidationErrors(['first_name', 'last_name', 'email', 'cell_phone']);
    $this->postJson('/api/customers', ['first_name' => 'X', 'last_name' => 'Y', 'email' => 'TAKEN@example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('asks for a last name on create and refuses to blank it on PATCH', function (): void {
    Sanctum::actingAs(customersApiUser());

    $this->postJson('/api/customers', ['first_name' => 'Ana', 'email' => 'ana@example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('last_name');

    $customer = Customer::factory()->create(['last_name' => 'Ruiz']);
    $this->patchJson("/api/customers/{$customer->uuid}", ['last_name' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('last_name');
    $this->patchJson("/api/customers/{$customer->uuid}", ['last_name' => 'Soto'])
        ->assertOk()
        ->assertJsonPath('data.last_name', 'Soto');
});

it('offers PATCH for a partial update and no PUT, which would promise a replacement', function (): void {
    Sanctum::actingAs(customersApiUser());
    [$property, $customer] = customersApiFixture();

    $this->putJson("/api/customers/{$customer->uuid}", ['first_name' => 'Nope'])->assertStatus(405);
    $this->putJson("/api/properties/{$property->uuid}", ['city' => 'Nope'])->assertStatus(405);

    $this->patchJson("/api/customers/{$customer->uuid}", ['occupation' => 'Roofer'])->assertOk();
    $this->patchJson("/api/properties/{$property->uuid}", ['city' => 'Austin'])->assertOk();
});

it('pages the customer list with a total, honours filters and caps the page size', function (): void {
    Sanctum::actingAs(customersApiUser());
    Customer::factory()->count(3)->create();
    Customer::factory()->create(['first_name' => 'Zed', 'email' => 'zed@example.com']);

    $this->getJson('/api/customers?per_page=2&page=2')->assertOk()
        ->assertJsonPath('total', 4)
        ->assertJsonPath('per_page', 2)
        ->assertJsonPath('current_page', 2)
        ->assertJsonCount(2, 'data');
    $this->getJson('/api/customers?search=zed')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/customers?per_page=500')->assertUnprocessable();
});

it('creates a property with its owner, then shows its people', function (): void {
    Sanctum::actingAs(customersApiUser());
    $owner = Customer::factory()->create(['first_name' => 'Ana', 'last_name' => 'Ruiz']);

    $this->postJson('/api/properties', [
        'address' => '1 API Way',
        'customers' => [['customer_uuid' => $owner->uuid, 'role' => 'owner']],
    ])
        ->assertCreated()
        ->assertJsonPath('data.address', '1 API Way')
        ->assertJsonPath('customers.0.full_name', 'Ana Ruiz')
        ->assertJsonPath('customers.0.role', 'owner')
        ->assertJsonMissingPath('data.id');

    $this->postJson('/api/properties', ['address' => '2 API Way'])->assertUnprocessable()->assertJsonValidationErrors('customers');
});

it('links, re-roles and unlinks a customer, and keeps an owner on the property', function (): void {
    Sanctum::actingAs(customersApiUser());
    [$property, $owner] = customersApiFixture();
    $partner = Customer::factory()->create();

    $this->putJson("/api/properties/{$property->uuid}/customers/{$partner->uuid}", ['role' => 'co-owner'])
        ->assertOk()
        ->assertJsonCount(2, 'customers');

    $this->putJson("/api/properties/{$property->uuid}/customers/{$owner->uuid}", ['role' => 'additional-signer'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    $this->deleteJson("/api/properties/{$property->uuid}/customers/{$owner->uuid}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer_uuid');

    $this->putJson("/api/properties/{$property->uuid}/customers/{$partner->uuid}", ['role' => 'owner'])->assertOk();
    $this->deleteJson("/api/properties/{$property->uuid}/customers/{$owner->uuid}")->assertNoContent();
    $this->deleteJson("/api/properties/{$property->uuid}/customers/{$owner->uuid}")->assertNotFound();
});

it('refuses to delete a last owner through the API, one or in bulk', function (): void {
    Sanctum::actingAs(customersApiUser());
    [, $owner] = customersApiFixture();

    $this->deleteJson("/api/customers/{$owner->uuid}")->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson('/api/customers/bulk-delete', ['uuids' => [$owner->uuid]])->assertUnprocessable();

    expect(Customer::query()->count())->toBe(1);
});

it('restores a property only with an active owner', function (): void {
    Sanctum::actingAs(customersApiUser());
    [$property, $owner] = customersApiFixture();

    $this->deleteJson("/api/properties/{$property->uuid}")->assertNoContent();
    $this->deleteJson("/api/customers/{$owner->uuid}")->assertNoContent();

    $this->postJson("/api/properties/{$property->uuid}/restore")->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson("/api/customers/{$owner->uuid}/restore")->assertOk();
    $this->postJson("/api/properties/{$property->uuid}/restore")->assertOk();
});

it('serves a capped customer picker and the exports', function (): void {
    Sanctum::actingAs(customersApiUser());
    Customer::factory()->count(25)->create();

    $this->getJson('/api/customers/options')->assertOk()->assertJsonCount(20);
    $this->getJson('/api/customers/options?search=zzzz-nobody')->assertOk()->assertJsonCount(0);

    $csv = $this->get('/api/customers/export/csv')->assertOk()->streamedContent();
    expect(substr_count($csv, "\n"))->toBeGreaterThanOrEqual(26);
    $this->get('/api/properties/export/csv')->assertOk();
});

it('keeps contact data out of the API picker for a token that may only edit properties', function (): void {
    Customer::factory()->create(['first_name' => 'Alice', 'last_name' => 'Smith', 'email' => 'alice.secret@example.com', 'cell_phone' => '+17135551234']);

    Sanctum::actingAs(customersApiUser([PermissionName::UpdateProperty]));
    $this->getJson('/api/customers/options?search=alice')->assertOk()->assertJsonPath('0.label', 'Alice Smith');
    $this->getJson('/api/customers/options?search=alice.secret')->assertOk()->assertJsonCount(0);
    $this->getJson('/api/customers/options?search=713')->assertOk()->assertJsonCount(0);

    Sanctum::actingAs(customersApiUser([PermissionName::ViewAnyCustomer]));
    $this->getJson('/api/customers/options?search=alice.secret')->assertOk()->assertJsonPath('0.label', 'Alice Smith — alice.secret@example.com');
});

it('answers property addresses on a customer only to someone who may view properties', function (): void {
    $customer = Customer::factory()->create();
    $property = Property::factory()->create(['address' => '8 Private Rd']);
    CustomerProperty::link($customer->id, $property->id, PropertyRole::Owner);
    $rights = [PermissionName::ViewCustomer, PermissionName::UpdateCustomer];

    Sanctum::actingAs(customersApiUser($rights));
    $this->getJson("/api/customers/{$customer->uuid}")->assertOk()->assertJsonPath('properties', []);
    $this->patchJson("/api/customers/{$customer->uuid}", ['occupation' => 'Baker'])
        ->assertOk()
        ->assertJsonPath('properties', []);

    Sanctum::actingAs(customersApiUser([...$rights, PermissionName::ViewProperty]));
    $this->getJson("/api/customers/{$customer->uuid}")
        ->assertOk()
        ->assertJsonPath('properties.0.address', '8 Private Rd');
});

it('gives customers and properties their own rate budgets', function (): void {
    Sanctum::actingAs(customersApiUser());

    $this->getJson('/api/customers')->assertHeader('X-RateLimit-Remaining', '59');
    $this->getJson('/api/properties')->assertHeader('X-RateLimit-Remaining', '59');
    $this->getJson('/api/customers')->assertHeader('X-RateLimit-Remaining', '58');
});

it('refuses a stale PATCH when the client says which version it read', function (): void {
    [$property, $customer] = customersApiFixture();
    Sanctum::actingAs(customersApiUser());
    $stale = $customer->updated_at?->subMinute()->toIso8601String();

    $this->patchJson("/api/customers/{$customer->uuid}", ['occupation' => 'Baker', 'updated_at' => $stale])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('updated_at');
    $this->patchJson("/api/properties/{$property->uuid}", ['address_2' => 'Unit 9', 'updated_at' => $stale])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('updated_at');

    // A client that sends no version keeps the old behaviour.
    $this->patchJson("/api/customers/{$customer->uuid}", ['occupation' => 'Baker'])->assertOk();
    $this->patchJson("/api/properties/{$property->uuid}", ['address_2' => 'Unit 9'])->assertOk();
});

it('drops coordinates that no longer describe an address changed without them', function (): void {
    $property = Property::factory()->create(['address' => '1 Old St', 'latitude' => '29.7604000', 'longitude' => '-95.3698000']);
    Sanctum::actingAs(customersApiUser());
    $url = "/api/properties/{$property->uuid}";

    // Same place: another unit, or the same street sent again.
    $this->patchJson($url, ['address_2' => 'Unit 9', 'address' => '1 Old St'])
        ->assertOk()
        ->assertJsonPath('data.latitude', '29.7604000');

    $this->patchJson($url, ['address' => '999 New Ave'])
        ->assertOk()
        ->assertJsonPath('data.latitude', null)
        ->assertJsonPath('data.longitude', null);

    $this->patchJson($url, ['city' => 'Austin', 'latitude' => '30.2672000', 'longitude' => '-97.7431000'])
        ->assertOk()
        ->assertJsonPath('data.latitude', '30.2672000')
        ->assertJsonPath('data.longitude', '-97.7431000');
});

it('reads the trashed filter as the boolean the API document declares', function (string $uri): void {
    Sanctum::actingAs(customersApiUser());
    customersApiFixture();

    $this->getJson("{$uri}?trashed=true")->assertOk()->assertJsonPath('total', 0);
    $this->getJson("{$uri}?trashed=false")->assertOk()->assertJsonPath('total', 1);
    $this->getJson("{$uri}?filter[trashed]=true")->assertOk()->assertJsonPath('total', 0);
    $this->getJson("{$uri}?trashed=yes")->assertUnprocessable();
})->with(['/api/customers', '/api/properties']);

it('needs a cell phone to add a customer', function (): void {
    Sanctum::actingAs(customersApiUser());
    $person = ['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'ana@example.com'];

    $this->postJson('/api/customers', $person)->assertUnprocessable()->assertJsonValidationErrors(['cell_phone']);
    $this->postJson('/api/customers', [...$person, 'cell_phone' => '  '])->assertUnprocessable()->assertJsonValidationErrors(['cell_phone']);
});
