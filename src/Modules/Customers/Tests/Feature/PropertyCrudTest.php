<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Customers\Actions\SavePropertyAction;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function propertyPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => preg_match('/_PROPERTY$/', $permission->value) === 1,
    ));
}

/** @param list<PermissionName>|null $permissions null grants every property permission */
function propertyActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? propertyPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** A property with its owner, the way the module always creates one. */
function propertyWithOwner(array $attributes = []): Property
{
    $property = Property::factory()->create($attributes);
    CustomerProperty::link(Customer::factory()->create()->id, $property->id, PropertyRole::Owner);

    return $property;
}

/** @return list<string> the addresses the list returns for a query string, in order */
function propertyAddresses(string $query = ''): array
{
    $addresses = [];

    test()->get('/properties'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$addresses): void {
            $page->component('Properties/Index', false);
            $addresses = array_column($page->toArray()['props']['properties']['data'], 'address');
        });

    return $addresses;
}

dataset('property routes', [
    'index' => ['GET', '/properties', PermissionName::ViewAnyProperty],
    'create' => ['GET', '/properties/create', PermissionName::CreateProperty],
    'store' => ['POST', '/properties', PermissionName::CreateProperty],
    'export' => ['GET', '/properties/export/csv', PermissionName::ExportProperty],
    'bulk delete' => ['POST', '/properties/bulk-delete', PermissionName::BulkDeleteProperty],
    'bulk restore' => ['POST', '/properties/bulk-restore', PermissionName::BulkRestoreProperty],
    'show' => ['GET', '/properties/{uuid}', PermissionName::ViewProperty],
    'edit' => ['GET', '/properties/{uuid}/edit', PermissionName::UpdateProperty],
    'update' => ['PUT', '/properties/{uuid}', PermissionName::UpdateProperty],
    'destroy' => ['DELETE', '/properties/{uuid}', PermissionName::DeleteProperty],
    'restore' => ['PATCH', '/properties/{uuid}/restore', PermissionName::RestoreProperty],
    'link' => ['PUT', '/properties/{uuid}/customers/{customer}', PermissionName::UpdateProperty],
    'unlink' => ['DELETE', '/properties/{uuid}/customers/{customer}', PermissionName::UpdateProperty],
]);

it('rejects guests', function (string $method, string $uri): void {
    $property = propertyWithOwner();
    $uri = str_replace(['{uuid}', '{customer}'], [$property->uuid, $property->customers()->sole()->uuid], $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('property routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        propertyPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $property = propertyWithOwner();
    $customer = $property->customers()->sole();

    $this->actingAs(propertyActor($others))
        ->json($method, str_replace(['{uuid}', '{customer}'], [$property->uuid, $customer->uuid], $uri), [
            'uuids' => [$property->uuid],
            'role' => 'co-owner',
        ])
        ->assertForbidden();

    expect(Property::query()->count())->toBe(1)->and(CustomerProperty::query()->count())->toBe(1);
})->with('property routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(propertyActor());
    $unknown = '/properties/0198f000-0000-7000-8000-000000000000';

    $this->get('/properties/1')->assertNotFound();
    $this->get($unknown)->assertNotFound();
    $this->get("{$unknown}/edit")->assertNotFound();
    $this->put($unknown, [])->assertNotFound();
    $this->delete($unknown)->assertNotFound();
    $this->patch("{$unknown}/restore")->assertNotFound();
});

it('creates a property with its people, in canonical form, ignoring server-owned fields', function (): void {
    $actor = propertyActor();
    $owner = Customer::factory()->create();
    $signer = Customer::factory()->create();

    $this->actingAs($actor)->post('/properties', [
        'address' => '  123   Main  St ',
        'address_2' => 'Unit 4',
        'city' => 'Houston',
        'state' => 'TX',
        'zip_code' => '77002',
        'country' => 'us',
        'latitude' => '29.7604267',
        'longitude' => '-95.3698028',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'created_by_id' => 999_999,
        'customers' => [
            ['customer_uuid' => $owner->uuid, 'role' => 'owner'],
            ['customer_uuid' => $signer->uuid, 'role' => 'additional-signer'],
        ],
    ])->assertRedirect();

    $property = Property::query()->sole();

    expect($property->address)->toBe('123 Main St')
        ->and($property->country)->toBe('US')
        ->and($property->latitude)->toBe('29.7604267')
        ->and($property->created_by_id)->toBe($actor->id)
        ->and($property->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000')
        ->and(CustomerProperty::query()->where('property_id', $property->id)->pluck('role')->map->value->sort()->values()->all())
        ->toBe(['additional-signer', 'owner']);
});

it('rejects invalid input with 422 and writes nothing', function (array $payload, string $field): void {
    $owner = Customer::factory()->create();
    $deleted = Customer::factory()->create();
    $deleted->delete();
    $payload = json_decode(str_replace(['OWNER', 'DELETED'], [$owner->uuid, $deleted->uuid], json_encode($payload, JSON_THROW_ON_ERROR)), true, flags: JSON_THROW_ON_ERROR);

    $this->actingAs(propertyActor())->postJson('/properties', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Property::query()->count())->toBe(0)->and(CustomerProperty::query()->count())->toBe(0);
})->with([
    'nothing' => [[], 'address'],
    'no people' => [['address' => '1 A St'], 'customers'],
    'empty people' => [['address' => '1 A St', 'customers' => []], 'customers'],
    'no owner' => [['address' => '1 A St', 'customers' => [['customer_uuid' => 'OWNER', 'role' => 'co-owner']]], 'customers'],
    'unknown customer' => [['address' => '1 A St', 'customers' => [['customer_uuid' => '0198f000-0000-7000-8000-000000000000', 'role' => 'owner']]], 'customers.0.customer_uuid'],
    'deleted customer' => [['address' => '1 A St', 'customers' => [['customer_uuid' => 'DELETED', 'role' => 'owner']]], 'customers.0.customer_uuid'],
    'bad role' => [['address' => '1 A St', 'customers' => [['customer_uuid' => 'OWNER', 'role' => 'landlord']]], 'customers.0.role'],
    'same person twice' => [['address' => '1 A St', 'customers' => [['customer_uuid' => 'OWNER', 'role' => 'owner'], ['customer_uuid' => 'OWNER', 'role' => 'co-owner']]], 'customers.1.customer_uuid'],
    'latitude out of range' => [['address' => '1 A St', 'latitude' => '91', 'customers' => [['customer_uuid' => 'OWNER', 'role' => 'owner']]], 'latitude'],
    'bad country' => [['address' => '1 A St', 'country' => 'USA', 'customers' => [['customer_uuid' => 'OWNER', 'role' => 'owner']]], 'country'],
    'long address' => [['address' => str_repeat('a', 256), 'customers' => [['customer_uuid' => 'OWNER', 'role' => 'owner']]], 'address'],
]);

it('creates a property with one person per role and refuses a fourth', function (): void {
    $roles = ['owner', 'co-owner', 'additional-signer', 'co-owner'];
    $people = Customer::factory()->count(4)->create()->values()->map(static fn (Customer $c, int $i): array => [
        'customer_uuid' => $c->uuid,
        'role' => $roles[$i],
    ])->all();
    $this->actingAs(propertyActor());

    $this->postJson('/properties', ['address' => '1 A St', 'customers' => $people])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customers');

    expect(fn () => app(SavePropertyAction::class)->execute(['address' => '1 A St'], customers: $people))
        ->toThrow(ValidationException::class)
        ->and(Property::query()->count())->toBe(0);

    $this->post('/properties', ['address' => '1 A St', 'customers' => array_slice($people, 0, 3)])->assertRedirect();

    expect(CustomerProperty::query()->count())->toBe(3);
});

it('refuses two people in one role, at the form and at the action', function (): void {
    [$first, $second] = Customer::factory()->count(2)->create();
    $people = [
        ['customer_uuid' => $first->uuid, 'role' => 'owner'],
        ['customer_uuid' => $second->uuid, 'role' => 'owner'],
    ];
    $this->actingAs(propertyActor());

    $this->postJson('/properties', ['address' => '9 Signer Way', 'customers' => $people])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customers.1.role');

    expect(fn () => app(SavePropertyAction::class)->execute(['address' => '9 Signer Way'], customers: $people))
        ->toThrow(ValidationException::class)
        ->and(Property::query()->count())->toBe(0);
});

it('keeps one active property per address, ignoring case, and lets a deleted one go', function (): void {
    $actor = propertyActor();
    $owner = Customer::factory()->create();
    $payload = static fn (array $extra = []): array => [
        'address' => '10 Oak Ave',
        'zip_code' => '77002',
        'customers' => [['customer_uuid' => $owner->uuid, 'role' => 'owner']],
        ...$extra,
    ];
    $this->actingAs($actor)->post('/properties', $payload())->assertRedirect();

    $this->postJson('/properties', $payload(['address' => '10 OAK AVE']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('address');

    // Another unit of the same building, and the same street in another ZIP code, are other properties.
    $this->post('/properties', $payload(['address_2' => 'Unit 2']))->assertRedirect();
    $this->post('/properties', $payload(['zip_code' => '77003']))->assertRedirect();

    $first = Property::query()->where('address', '10 Oak Ave')->whereNull('address_2')->where('zip_code', '77002')->sole();
    $this->delete("/properties/{$first->uuid}")->assertRedirect();
    $this->post('/properties', $payload())->assertRedirect();

    expect(Property::query()->count())->toBe(3)->and(Property::onlyTrashed()->count())->toBe(1);
});

it('lets the database refuse a duplicate address that slipped past the action', function (): void {
    $address = ['address' => '5 Elm St', 'city' => 'Houston', 'state' => 'TX', 'zip_code' => '77002'];
    Property::factory()->create($address);

    expect(fn () => Property::factory()->create([...$address, 'address' => '5 ELM ST', 'city' => 'HOUSTON']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps the same street in two cities apart when no ZIP code was given', function (): void {
    $actor = propertyActor();
    $owner = Customer::factory()->create();
    $payload = static fn (array $extra = []): array => [
        'address' => '100 Main St',
        'customers' => [['customer_uuid' => $owner->uuid, 'role' => 'owner']],
        ...$extra,
    ];

    $this->actingAs($actor)->post('/properties', $payload(['city' => 'Houston', 'state' => 'TX']))->assertRedirect();
    $this->post('/properties', $payload(['city' => 'Dallas', 'state' => 'TX']))->assertRedirect();
    $this->post('/properties', $payload(['city' => 'Houston', 'state' => 'LA']))->assertRedirect();

    // The same street, city and state, whatever the case, is still one property.
    $this->postJson('/properties', $payload(['city' => 'HOUSTON', 'state' => 'tx']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('address');

    expect(Property::query()->count())->toBe(3);
});

it('updates the address fields only and never touches who is on the property', function (): void {
    $this->actingAs(propertyActor());
    $property = propertyWithOwner(['address' => '1 Old Rd', 'city' => 'Austin']);
    $stranger = Customer::factory()->create();

    $this->put("/properties/{$property->uuid}", [
        'city' => 'Dallas',
        'country' => 'ca',
        'customers' => [['customer_uuid' => $stranger->uuid, 'role' => 'owner']],
    ])->assertRedirect();

    expect($property->refresh()->city)->toBe('Dallas')
        ->and($property->address)->toBe('1 Old Rd')
        ->and($property->country)->toBe('CA')
        ->and($property->links()->count())->toBe(1);

    // The edited property is now in Dallas (CA), so the clash needs the same city and state.
    $other = propertyWithOwner(['address' => '9 Taken St', 'zip_code' => '1', 'country' => 'CA', 'city' => 'Dallas', 'state' => $property->state]);
    $this->putJson("/properties/{$property->uuid}", ['address' => '9 Taken St', 'zip_code' => '1'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('address');
    expect($other->refresh()->address)->toBe('9 Taken St');
});

it('deletes and restores a property, and refuses to restore onto an address now in use', function (): void {
    $this->actingAs(propertyActor());
    $property = propertyWithOwner(['address' => '7 Pine Ct', 'city' => 'Houston', 'state' => 'TX', 'zip_code' => '77004']);

    $this->delete("/properties/{$property->uuid}")->assertRedirect();
    expect(Property::query()->count())->toBe(0);

    $this->patch("/properties/{$property->uuid}/restore")->assertRedirect();
    expect(Property::query()->count())->toBe(1);

    $this->delete("/properties/{$property->uuid}")->assertRedirect();
    propertyWithOwner(['address' => '7 pine ct', 'city' => 'Houston', 'state' => 'TX', 'zip_code' => '77004']);

    $this->patchJson("/properties/{$property->uuid}/restore")->assertUnprocessable()->assertJsonValidationErrors('uuids');
    expect(Property::onlyTrashed()->count())->toBe(1);
});

it('bulk deletes and restores, skipping unknown ids', function (): void {
    $this->actingAs(propertyActor());
    $rows = collect([propertyWithOwner(), propertyWithOwner()]);
    $unknown = '0198f000-0000-7000-8000-000000000000';

    $this->post('/properties/bulk-delete', ['uuids' => [...$rows->pluck('uuid')->all(), $unknown]])
        ->assertSessionHas('status', '2 properties deleted.');
    expect(Property::query()->count())->toBe(0);

    $this->post('/properties/bulk-restore', ['uuids' => $rows->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 properties restored.');
    expect(Property::query()->count())->toBe(2);

    $this->postJson('/properties/bulk-delete', ['uuids' => []])->assertUnprocessable();
});

it('lists with every filter combined, and rejects a bad one', function (): void {
    $this->actingAs(propertyActor());
    $austin = propertyWithOwner(['address' => '1 Alpha St', 'city' => 'Austin', 'state' => 'TX', 'zip_code' => '78701']);
    $miami = propertyWithOwner(['address' => '2 Bravo St', 'city' => 'Miami', 'state' => 'FL', 'zip_code' => '33101']);
    $miami->forceFill(['created_at' => '2026-01-10 15:00:00'])->save();
    $gone = propertyWithOwner(['address' => '3 Gone St']);
    $gone->delete();
    $owner = $austin->customers()->sole();

    expect(propertyAddresses('?sort=address'))->toBe(['1 Alpha St', '2 Bravo St'])
        ->and(propertyAddresses('?sort=-address'))->toBe(['2 Bravo St', '1 Alpha St'])
        ->and(propertyAddresses('?search=miami'))->toBe(['2 Bravo St'])
        ->and(propertyAddresses('?search=bravo+33101'))->toBe(['2 Bravo St'])
        ->and(propertyAddresses('?search=%25'))->toBe([])
        ->and(propertyAddresses('?state=tx'))->toBe(['1 Alpha St'])
        ->and(propertyAddresses('?state=T'))->toBe([])
        ->and(propertyAddresses('?customer='.$owner->uuid))->toBe(['1 Alpha St'])
        ->and(propertyAddresses('?created_from=2026-01-10&created_to=2026-01-10'))->toBe(['2 Bravo St'])
        ->and(propertyAddresses('?state=fl&created_to=2026-01-09'))->toBe([])
        ->and(propertyAddresses('?trashed=1'))->toBe(['3 Gone St']);

    $this->getJson('/properties?customer=not-a-uuid')->assertUnprocessable();
    $this->getJson('/properties?country=USA')->assertUnprocessable();
    $this->getJson('/properties?created_from=2026-02-01&created_to=2026-01-01')->assertUnprocessable();
    $this->getJson('/properties?sort=latitude')->assertUnprocessable();
    $this->getJson('/properties?per_page=101')->assertUnprocessable();
});

it('shows a property with its people by name and role only, deleted ones included, and never a numeric id', function (): void {
    $this->actingAs(propertyActor());
    $property = Property::factory()->create();
    $owner = Customer::factory()->create(['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'ana@example.com', 'cell_phone' => '+17135550001']);
    CustomerProperty::link($owner->id, $property->id, PropertyRole::Owner);

    $this->get("/properties/{$property->uuid}")
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($owner): void {
            $page->component('Properties/Show', false)
                ->where('property.customers.0.customer_uuid', $owner->uuid)
                ->where('property.customers.0.full_name', 'Ana Ruiz')
                ->where('property.customers.0.role', 'owner')
                ->has('roles', 3);

            $json = json_encode($page->toArray()['props']['property'], JSON_THROW_ON_ERROR);
            expect($json)->not->toContain('"id"')->not->toContain('ana@example.com')->not->toContain('7135550001');
        });

    $property->delete();
    $this->get("/properties/{$property->uuid}")->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('canRestore', true)->where('canUpdate', false),
    );
});

it('gives the property form the browser maps key, and starts it from a customer by name only', function (): void {
    config(['services.google.maps_key' => 'browser-key']);
    $this->actingAs(propertyActor());
    $customer = Customer::factory()->create(['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'ana@example.com']);

    $this->get('/properties/create')->assertOk()->assertInertia(
        fn (Assert $page) => $page->component('Properties/Create', false)
            ->where('googleMapsApiKey', 'browser-key')
            ->where('initialCustomer', null)
            ->has('roles', 3),
    );

    $this->get("/properties/create?customer={$customer->uuid}")->assertOk()->assertInertia(function (Assert $page) use ($customer): void {
        $page->where('initialCustomer.value', $customer->uuid)->where('initialCustomer.label', 'Ana Ruiz');

        $json = json_encode($page->toArray()['props']['initialCustomer'], JSON_THROW_ON_ERROR);
        expect($json)->not->toContain('ana@example.com');
    });

    $this->get('/properties/create?customer=not-a-uuid')->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('initialCustomer', null),
    );

    $customer->delete();
    $this->get("/properties/create?customer={$customer->uuid}")->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('initialCustomer', null),
    );

    $property = propertyWithOwner();
    $this->get("/properties/{$property->uuid}/edit")->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('googleMapsApiKey', 'browser-key'),
    );
});

it('counts customers once per page, without a query per property', function (): void {
    $this->actingAs(propertyActor());

    foreach (range(1, 3) as $i) {
        propertyWithOwner(['address' => "{$i} Count St"]);
    }

    $queries = 0;
    DB::listen(static function () use (&$queries): void {
        $queries++;
    });

    $this->get('/properties')->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('properties.data.0.customers_count', 1),
    );

    expect($queries)->toBeLessThan(12);
});

it('keeps the address out of the audit log', function (): void {
    $this->actingAs(propertyActor());
    $owner = Customer::factory()->create();

    $this->post('/properties', [
        'address' => '42 Secret Lane',
        'city' => 'Houston',
        'customers' => [['customer_uuid' => $owner->uuid, 'role' => 'owner']],
    ])->assertRedirect();
    $property = Property::query()->sole();
    $this->put("/properties/{$property->uuid}", ['city' => 'Dallas'])->assertRedirect();

    $log = Activity::query()->where('log_name', 'property')->get();
    $dump = json_encode($log->map->only(['description', 'attribute_changes'])->all(), JSON_THROW_ON_ERROR);

    expect($log->firstWhere('description', 'updated')->attribute_changes['changed'])->toBe(['city'])
        ->and($dump)->not->toContain('Secret')->not->toContain('Dallas')->not->toContain('Houston');
});

it('exports the filtered list as CSV and audits the export', function (): void {
    $this->actingAs(propertyActor());
    propertyWithOwner(['address' => '=SUM(1+1)', 'city' => 'Austin']);
    propertyWithOwner(['address' => '8 Other St', 'city' => 'Miami']);

    $csv = $this->get('/properties/export/csv?search=austin')->assertOk()->streamedContent();

    expect($csv)->toContain('Address')->toContain('Created at (UTC)')->toContain("'=SUM(1+1)")->not->toContain('8 Other St');
    expect(Activity::query()->where('description', 'property.exported')->exists())->toBeTrue();
});

it('audits an export when it starts, so a download dropped before the end still leaves a trace', function (): void {
    $this->actingAs(propertyActor());
    propertyWithOwner();
    propertyWithOwner();

    // The response is built but never read: what a client that disconnects leaves behind.
    $this->get('/properties/export/csv')->assertOk();

    $started = Activity::query()->where('description', 'property.export_started')->sole();

    expect($started->getProperty('format'))->toBe('csv')
        ->and($started->getProperty('rows'))->toBe(2)
        ->and(Activity::query()->where('description', 'property.exported')->exists())->toBeFalse();

    // A request refused before any row is produced is not an export.
    Activity::query()->delete();
    $this->getJson('/properties/export/csv?created_from=bad')->assertUnprocessable();
    expect(Activity::query()->where('description', 'property.export_started')->exists())->toBeFalse();
});

it('reads a date range as days in the zone sent with it, in the list and the export', function (): void {
    $this->actingAs(propertyActor());
    // 02:00 UTC on the 11th is still the evening of the 10th in Chicago.
    propertyWithOwner(['address' => '5 Evening Way'])->forceFill(['created_at' => '2026-01-11 02:00:00'])->save();
    $day = '?filter[created_from]=2026-01-10&filter[created_to]=2026-01-10';

    expect(propertyAddresses($day.'&filter[timezone]=America/Chicago'))->toBe(['5 Evening Way'])
        ->and(propertyAddresses($day))->toBe([])
        ->and(propertyAddresses($day.'&filter[timezone]=Asia/Calcutta'))->toBe([]);

    expect($this->get('/properties/export/csv'.$day.'&filter[timezone]=America/Chicago')->assertOk()->streamedContent())
        ->toContain('5 Evening Way');
    expect($this->get('/properties/export/csv'.$day)->assertOk()->streamedContent())
        ->not->toContain('5 Evening Way');

    $this->getJson('/properties'.$day.'&filter[timezone]=Mars/Olympus')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('timezone');
});

it('sends each edit screen the record only, never the related people or addresses', function (): void {
    $this->actingAs(propertyActor([...propertyPermissions(), PermissionName::UpdateCustomer]));
    $property = propertyWithOwner(['address' => '8 Private Rd']);
    $owner = $property->customers()->sole();

    $this->get("/properties/{$property->uuid}/edit")->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('property.address', '8 Private Rd')->missing('property.data')->missing('property.customers'),
    );
    $this->get("/customers/{$owner->uuid}/edit")->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('customer.email', $owner->email)->missing('customer.data')->missing('customer.properties'),
    );
});

it('refuses a permission the cache has not seen, although the sidebar list already has it', function (): void {
    $user = User::factory()->create();
    app(PermissionRegistrar::class)->getPermissions();

    // Written without model events, so nothing flushes the cache: the state a
    // seed run against this database from another cache store leaves behind.
    Permission::query()->insert([
        'uuid' => (string) Str::uuid7(),
        'name' => PermissionName::ViewAnyProperty->value,
        'guard_name' => 'web',
    ]);
    DB::table(config('permission.table_names.model_has_permissions'))->insert([
        'permission_id' => Permission::query()->where('name', PermissionName::ViewAnyProperty->value)->value('id'),
        config('permission.column_names.model_morph_key') => $user->getKey(),
        'model_type' => $user->getMorphClass(),
    ]);

    expect($user->getAllPermissions()->pluck('name'))->toContain(PermissionName::ViewAnyProperty->value);
    $this->actingAs($user)->get('/properties')->assertForbidden();

    Artisan::call('permission:cache-reset');

    $this->actingAs($user->fresh())->get('/properties')->assertOk();
});

it('refuses to save over a change made after the form was opened', function (): void {
    $this->actingAs(propertyActor());
    $property = Property::factory()->create(['address_2' => 'Unit 1']);
    $url = "/properties/{$property->uuid}";
    $opened = $property->updated_at?->toIso8601String();
    $this->travel(1)->minutes();

    $this->put($url, ['address_2' => 'Unit 2', 'updated_at' => $opened])->assertSessionHasNoErrors();
    $this->putJson($url, ['address_2' => 'Unit 3', 'updated_at' => $opened])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('updated_at');
    expect($property->refresh()->address_2)->toBe('Unit 2');

    $this->put($url, ['address_2' => 'Unit 3', 'updated_at' => $property->updated_at?->toIso8601String()])
        ->assertSessionHasNoErrors();
    expect($property->refresh()->address_2)->toBe('Unit 3');
});
