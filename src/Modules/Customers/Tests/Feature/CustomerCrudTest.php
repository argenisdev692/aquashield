<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Support\ExportLimit;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function customerPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => preg_match('/_CUSTOMER$/', $permission->value) === 1,
    ));
}

/** @param list<PermissionName>|null $permissions null grants every customer permission */
function customerActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? customerPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> the e-mails the list returns for a query string, in order */
function customerEmails(string $query = ''): array
{
    $emails = [];

    test()->get('/customers'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$emails): void {
            $page->component('Customers/Index', false);
            $emails = array_column($page->toArray()['props']['customers']['data'], 'email');
        });

    return $emails;
}

dataset('customer routes', [
    'index' => ['GET', '/customers', PermissionName::ViewAnyCustomer],
    'create' => ['GET', '/customers/create', PermissionName::CreateCustomer],
    'store' => ['POST', '/customers', PermissionName::CreateCustomer],
    'export' => ['GET', '/customers/export/csv', PermissionName::ExportCustomer],
    'bulk delete' => ['POST', '/customers/bulk-delete', PermissionName::BulkDeleteCustomer],
    'bulk restore' => ['POST', '/customers/bulk-restore', PermissionName::BulkRestoreCustomer],
    'show' => ['GET', '/customers/{uuid}', PermissionName::ViewCustomer],
    'edit' => ['GET', '/customers/{uuid}/edit', PermissionName::UpdateCustomer],
    'update' => ['PUT', '/customers/{uuid}', PermissionName::UpdateCustomer],
    'destroy' => ['DELETE', '/customers/{uuid}', PermissionName::DeleteCustomer],
    'restore' => ['PATCH', '/customers/{uuid}/restore', PermissionName::RestoreCustomer],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', Customer::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('customer routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        customerPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $customer = Customer::factory()->create();

    $this->actingAs(customerActor($others))
        ->json($method, str_replace('{uuid}', $customer->uuid, $uri), ['uuids' => [$customer->uuid]])
        ->assertForbidden();

    expect(Customer::query()->count())->toBe(1);
})->with('customer routes');

it('serves the customer picker to whoever lists customers or edits a property, and to nobody else', function (): void {
    Customer::factory()->create(['first_name' => 'Alice', 'last_name' => 'Smith', 'email' => 'alice@example.com']);

    $this->actingAs(customerActor([PermissionName::ViewAnyCustomer]))
        ->getJson('/customers/options?search=smi')
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.label', 'Alice Smith — alice@example.com');

    $this->actingAs(customerActor([PermissionName::UpdateProperty]))->getJson('/customers/options')->assertOk();
    $this->actingAs(customerActor([PermissionName::ViewCustomer]))->getJson('/customers/options')->assertForbidden();
});

it('gives a property editor names only, and never lets the picker probe contact data', function (): void {
    Customer::factory()->create([
        'first_name' => 'Alice',
        'last_name' => 'Smith',
        'email' => 'alice.secret@example.com',
        'cell_phone' => '+17135551234',
        'occupation' => 'Plumber',
    ]);

    foreach ([PermissionName::CreateProperty, PermissionName::UpdateProperty] as $permission) {
        $this->actingAs(customerActor([$permission]));

        // The name is found and shown without the e-mail.
        $this->getJson('/customers/options?search=alice')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.label', 'Alice Smith');

        // The e-mail, the phone and the occupation are not searchable.
        foreach (['alice.secret', 'example.com', '713', '5551234', 'plumber'] as $probe) {
            $this->getJson('/customers/options?search='.$probe)->assertOk()->assertJsonCount(0);
        }
    }

    // Whoever may list customers still sees and searches the contact data.
    $this->actingAs(customerActor([PermissionName::ViewAnyCustomer]));
    $this->getJson('/customers/options?search=alice.secret')->assertOk()->assertJsonPath('0.label', 'Alice Smith — alice.secret@example.com');
    $this->getJson('/customers/options?search=713')->assertOk()->assertJsonCount(1);
});

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(customerActor());
    $unknown = '/customers/0198f000-0000-7000-8000-000000000000';

    $this->get('/customers/1')->assertNotFound();
    $this->get($unknown)->assertNotFound();
    $this->get("{$unknown}/edit")->assertNotFound();
    $this->put($unknown, [])->assertNotFound();
    $this->delete($unknown)->assertNotFound();
    $this->patch("{$unknown}/restore")->assertNotFound();
});

it('creates a customer in canonical form and ignores server-owned fields', function (): void {
    $actor = customerActor();

    $this->actingAs($actor)->post('/customers', [
        'first_name' => '  Maria   José ',
        'last_name' => 'Pérez',
        'email' => ' MARIA@Example.COM ',
        'cell_phone' => '(713) 555-1234',
        'occupation' => 'Teacher',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'created_by_id' => 999_999,
    ])->assertRedirect();

    $customer = Customer::query()->sole();

    expect($customer->first_name)->toBe('Maria José')
        ->and($customer->email)->toBe('maria@example.com')
        ->and($customer->cell_phone)->toBe('+17135551234')
        ->and($customer->created_by_id)->toBe($actor->id)
        ->and($customer->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000');
});

it('rejects invalid input with 422', function (array $payload, string $field): void {
    $this->actingAs(customerActor())->postJson('/customers', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Customer::query()->count())->toBe(0);
})->with([
    'nothing' => [[], 'first_name'],
    'no first name' => [['last_name' => 'Ruiz', 'email' => 'a@example.com'], 'first_name'],
    'no last name' => [['first_name' => 'Ana', 'email' => 'a@example.com'], 'last_name'],
    'blank last name' => [['first_name' => 'Ana', 'last_name' => '   ', 'email' => 'a@example.com'], 'last_name'],
    'no e-mail' => [['first_name' => 'Ana', 'last_name' => 'Ruiz'], 'email'],
    'bad e-mail' => [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'not-an-email'], 'email'],
    'long name' => [['first_name' => str_repeat('ab', 26), 'last_name' => 'Ruiz', 'email' => 'a@example.com'], 'first_name'],
    'digits in a name' => [['first_name' => 'Ana2', 'last_name' => 'Ruiz', 'email' => 'a@example.com'], 'first_name'],
    'punctuation in a last name' => [['first_name' => 'Ana', 'last_name' => 'Ruiz!', 'email' => 'a@example.com'], 'last_name'],
    'bad phone' => [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'a@example.com', 'cell_phone' => 'call me'], 'cell_phone'],
]);

it('keeps one active customer per e-mail, ignoring case, and lets a deleted one go', function (): void {
    $this->actingAs(customerActor());
    $first = Customer::factory()->create(['email' => 'dup@example.com']);

    $this->postJson('/customers', ['first_name' => 'Other', 'last_name' => 'Person', 'email' => 'DUP@example.com', 'cell_phone' => '7135550001'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $this->delete("/customers/{$first->uuid}")->assertRedirect();

    $this->post('/customers', ['first_name' => 'Other', 'last_name' => 'Person', 'email' => 'dup@example.com', 'cell_phone' => '7135550001'])->assertRedirect();

    expect(Customer::query()->count())->toBe(1)->and(Customer::onlyTrashed()->count())->toBe(1);
});

it('never lets a last name be blanked, but keeps a row saved before the rule until it is edited', function (): void {
    $this->actingAs(customerActor());
    $legacy = Customer::factory()->create(['first_name' => 'Old', 'last_name' => null, 'email' => 'old@example.com']);

    // A write that does not touch the name leaves it as it was.
    $this->put("/customers/{$legacy->uuid}", ['occupation' => 'Pilot'])->assertRedirect();
    expect($legacy->refresh()->last_name)->toBeNull();

    // A write that sends the name must send a real one.
    $this->putJson("/customers/{$legacy->uuid}", ['last_name' => '  '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('last_name');
    $this->put("/customers/{$legacy->uuid}", ['first_name' => 'Old', 'last_name' => 'timer'])->assertRedirect();
    expect($legacy->refresh()->last_name)->toBe('Timer');
});

it('lets the database refuse a duplicate e-mail that slipped past validation', function (): void {
    Customer::factory()->create(['email' => 'race@example.com']);

    expect(fn () => Customer::factory()->create(['email' => 'RACE@example.com']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('updates a customer, keeps its own e-mail and refuses another customer\'s', function (): void {
    $this->actingAs(customerActor());
    $customer = Customer::factory()->create(['email' => 'mine@example.com', 'occupation' => 'Nurse']);
    Customer::factory()->create(['email' => 'taken@example.com']);

    $this->put("/customers/{$customer->uuid}", ['email' => 'mine@example.com', 'occupation' => 'Doctor'])->assertRedirect();
    expect($customer->refresh()->occupation)->toBe('Doctor');

    $this->putJson("/customers/{$customer->uuid}", ['email' => 'taken@example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('deletes and restores, and refuses to restore onto an e-mail now in use', function (): void {
    $this->actingAs(customerActor());
    $old = Customer::factory()->create(['email' => 'back@example.com']);

    $this->delete("/customers/{$old->uuid}")->assertRedirect();
    expect(Customer::query()->count())->toBe(0);

    $this->patch("/customers/{$old->uuid}/restore")->assertRedirect();
    expect(Customer::query()->count())->toBe(1);

    $this->delete("/customers/{$old->uuid}")->assertRedirect();
    Customer::factory()->create(['email' => 'back@example.com']);

    $this->patchJson("/customers/{$old->uuid}/restore")->assertUnprocessable()->assertJsonValidationErrors('uuids');
    expect(Customer::onlyTrashed()->count())->toBe(1);
});

it('bulk deletes and restores, skipping unknown ids', function (): void {
    $this->actingAs(customerActor());
    $rows = Customer::factory()->count(2)->create();
    $unknown = '0198f000-0000-7000-8000-000000000000';

    $this->post('/customers/bulk-delete', ['uuids' => [...$rows->pluck('uuid')->all(), $unknown]])
        ->assertRedirect()
        ->assertSessionHas('status', '2 customers deleted.');
    expect(Customer::query()->count())->toBe(0);

    $this->post('/customers/bulk-restore', ['uuids' => $rows->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 customers restored.');
    expect(Customer::query()->count())->toBe(2);

    $this->postJson('/customers/bulk-delete', ['uuids' => []])->assertUnprocessable();
    $this->postJson('/customers/bulk-delete', ['uuids' => ['nope']])->assertUnprocessable();
});

it('refuses a PDF over the row ceiling before it renders or audits anything', function (): void {
    $this->actingAs(customerActor());
    Customer::factory()->count(ExportLimit::PDF_CHUNKED + 1)->create();

    $this->getJson('/customers/export/pdf')->assertUnprocessable();

    expect(Activity::query()->where('description', 'customer.export_started')->exists())->toBeFalse();
});

it('lists with every filter combined, and rejects a bad one', function (): void {
    $this->actingAs(customerActor());
    Customer::factory()->create(['first_name' => 'Alice', 'last_name' => 'Smith', 'email' => 'alice@example.com', 'cell_phone' => '+17135551234', 'occupation' => 'Adjuster']);
    $bob = Customer::factory()->create(['first_name' => 'Bob', 'last_name' => 'Jones', 'email' => 'bob@example.com', 'cell_phone' => '+12815559876', 'occupation' => 'Adjuster']);
    $bob->forceFill(['created_at' => '2026-01-10 15:00:00'])->save();
    $gone = Customer::factory()->create(['email' => 'gone@example.com']);
    $gone->delete();

    expect(customerEmails('?sort=last_name'))->toBe(['bob@example.com', 'alice@example.com'])
        ->and(customerEmails('?sort=-last_name'))->toBe(['alice@example.com', 'bob@example.com'])
        ->and(customerEmails('?search=smith'))->toBe(['alice@example.com'])
        ->and(customerEmails('?search=ali+smi'))->toBe(['alice@example.com'])
        ->and(customerEmails('?search=(713)+555-1234'))->toBe(['alice@example.com'])
        ->and(customerEmails('?search=%25'))->toBe([])
        ->and(customerEmails('?created_from=2026-01-10&created_to=2026-01-10'))->toBe(['bob@example.com'])
        ->and(customerEmails('?created_to=2026-01-09'))->toBe([])
        ->and(customerEmails('?trashed=1'))->toBe(['gone@example.com']);

    $this->getJson('/customers?created_from=2026-02-01&created_to=2026-01-01')->assertUnprocessable();
    $this->getJson('/customers?sort=password')->assertUnprocessable();
    $this->getJson('/customers?per_page=101')->assertUnprocessable();
    $this->getJson('/customers?page=0')->assertUnprocessable();
});

it('shows a customer with its properties and role, deleted ones included, and never a numeric id', function (): void {
    $this->actingAs(customerActor([...customerPermissions(), PermissionName::ViewProperty]));
    $customer = Customer::factory()->create();
    $property = Property::factory()->create();
    CustomerProperty::link($customer->id, $property->id, PropertyRole::CoOwner);

    $this->get("/customers/{$customer->uuid}")
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($property): void {
            $page->component('Customers/Show', false)
                ->where('customer.data.properties_count', null)
                ->where('customer.properties.0.property_uuid', $property->uuid)
                ->where('customer.properties.0.role', 'co-owner')
                ->where('customer.properties.0.role_label', 'Co-owner');

            expect(json_encode($page->toArray()['props']['customer'], JSON_THROW_ON_ERROR))->not->toContain('"id"');
        });

    $customer->delete();
    $this->get("/customers/{$customer->uuid}")->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('canRestore', true)->where('canUpdate', false),
    );
});

it('sends no property address to someone who may not view properties', function (): void {
    $this->actingAs(customerActor());
    $customer = Customer::factory()->create();
    $property = Property::factory()->create(['address' => '8 Private Rd']);
    CustomerProperty::link($customer->id, $property->id, PropertyRole::Owner);

    $this->get("/customers/{$customer->uuid}")->assertOk()->assertInertia(function (Assert $page): void {
        $page->where('customer.properties', []);

        expect(json_encode($page->toArray()['props'], JSON_THROW_ON_ERROR))->not->toContain('8 Private Rd');
    });
});

it('counts properties once per page, without a query per customer', function (): void {
    $this->actingAs(customerActor());
    $property = Property::factory()->create();

    foreach (Customer::factory()->count(3)->create() as $customer) {
        CustomerProperty::link($customer->id, $property->id, PropertyRole::Owner);
    }

    $queries = 0;
    DB::listen(static function () use (&$queries): void {
        $queries++;
    });

    $this->get('/customers')->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('customers.data.0.properties_count', 1),
    );

    // Session, auth, permissions, the page and its count: a fixed number, whatever the page size.
    expect($queries)->toBeLessThan(12);
});

it('keeps personal data out of the audit log', function (): void {
    $this->actingAs(customerActor());

    $this->post('/customers', ['first_name' => 'Zelda', 'last_name' => 'Fitz', 'email' => 'zelda@example.com', 'cell_phone' => '7135550000'])->assertRedirect();
    $customer = Customer::query()->sole();
    $this->put("/customers/{$customer->uuid}", ['first_name' => 'Zora', 'email' => 'zora@example.com'])->assertRedirect();
    $this->delete("/customers/{$customer->uuid}")->assertRedirect();

    $log = Activity::query()->where('log_name', 'customer')->get();
    $dump = json_encode($log->map->only(['description', 'properties'])->all(), JSON_THROW_ON_ERROR);

    $update = $log->firstWhere('description', 'updated');

    expect($log->pluck('description')->all())->toContain('created', 'updated', 'deleted')
        // Which fields changed is kept; what they changed to is not.
        ->and($update->attribute_changes['changed'])->toBe(['first_name', 'email'])
        ->and($dump)->not->toContain('zelda')->not->toContain('zora')->not->toContain('Zelda')->not->toContain('7135550000');
});

it('exports the filtered list as CSV, neutralises formulas and audits the export', function (): void {
    $this->actingAs(customerActor());
    Customer::factory()->create(['first_name' => '=HYPERLINK("http://evil")', 'last_name' => 'Smith', 'email' => 'evil@example.com', 'cell_phone' => '+17135551234']);
    Customer::factory()->create(['first_name' => 'Bob', 'last_name' => 'Jones', 'email' => 'bob@example.com']);

    $csv = $this->get('/customers/export/csv?search=smith')->assertOk()->streamedContent();

    expect($csv)->toContain('First name')
        ->toContain('Created at (UTC)')
        ->toContain("'=HYPERLINK")
        ->toContain('(713) 555-1234')
        ->not->toContain('bob@example.com');

    expect(Activity::query()->where('description', 'customer.exported')->exists())->toBeTrue();
});

it('audits an export when it starts, so a download dropped before the end still leaves a trace', function (): void {
    $this->actingAs(customerActor());
    Customer::factory()->count(3)->create();

    // The response is built but never read: what a client that disconnects leaves behind.
    $this->get('/customers/export/csv?search=')->assertOk();

    $started = Activity::query()->where('description', 'customer.export_started')->sole();

    expect($started->getProperty('format'))->toBe('csv')
        ->and($started->getProperty('rows'))->toBe(3)
        ->and(Activity::query()->where('description', 'customer.exported')->exists())->toBeFalse();

    // Read to the end, it also leaves the completion entry.
    $this->get('/customers/export/csv')->assertOk()->streamedContent();
    expect(Activity::query()->where('description', 'customer.exported')->count())->toBe(1);

    // A request refused before any row is produced is not an export.
    Activity::query()->delete();
    $this->getJson('/customers/export/csv?created_from=bad')->assertUnprocessable();
    expect(Activity::query()->where('description', 'customer.export_started')->exists())->toBeFalse();
});

it('refuses an export outside the format list or over the filters\' contract', function (): void {
    $this->actingAs(customerActor());

    $this->get('/customers/export/exe')->assertNotFound();
    $this->getJson('/customers/export/csv?created_from=bad')->assertUnprocessable();
});

it('reads a date range as days in the zone sent with it, in the list and the export', function (): void {
    $this->actingAs(customerActor());
    // 02:00 UTC on the 11th is still the evening of the 10th in Chicago.
    Customer::factory()->create(['email' => 'evening@example.com'])
        ->forceFill(['created_at' => '2026-01-11 02:00:00'])->save();
    $day = '?filter[created_from]=2026-01-10&filter[created_to]=2026-01-10';

    expect(customerEmails($day.'&filter[timezone]=America/Chicago'))->toBe(['evening@example.com'])
        ->and(customerEmails($day))->toBe([])
        // A browser may still report a renamed zone; it is accepted.
        ->and(customerEmails($day.'&filter[timezone]=Asia/Calcutta'))->toBe([]);

    expect($this->get('/customers/export/csv'.$day.'&filter[timezone]=America/Chicago')->assertOk()->streamedContent())
        ->toContain('evening@example.com');
    expect($this->get('/customers/export/csv'.$day)->assertOk()->streamedContent())
        ->not->toContain('evening@example.com');

    $this->getJson('/customers'.$day.'&filter[timezone]=Mars/Olympus')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('timezone');
});

it('needs a cell phone to add a customer from the web, and not to edit one', function (): void {
    $this->actingAs(customerActor());
    $person = ['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'ana@example.com'];

    $this->post('/customers', $person)->assertSessionHasErrors('cell_phone');
    expect(Customer::query()->count())->toBe(0);

    $customer = Customer::factory()->create($person);
    $this->put('/customers/'.$customer->uuid, [...$person, 'cell_phone' => ''])->assertSessionHasNoErrors();
});

it('capitalizes names and the occupation on write, keeping mixed case and acronyms', function (): void {
    $this->actingAs(customerActor())->post('/customers', [
        'first_name' => 'maria josé',
        'last_name' => "MCDONALD o'brien",
        'email' => 'caps@example.com',
        'cell_phone' => '7135550003',
        'occupation' => 'HVAC technician / roofer',
    ])->assertRedirect();

    $this->assertDatabaseHas('customers', [
        'first_name' => 'Maria José',
        'last_name' => "Mcdonald O'Brien",
        'occupation' => 'HVAC Technician / Roofer',
    ]);
});

it('shows a row stored in lower case capitalized, without rewriting it', function (): void {
    $customer = Customer::factory()->create();
    DB::table('customers')->where('id', $customer->id)
        ->update(['first_name' => 'ana', 'last_name' => 'de la cruz', 'occupation' => 'nurse']);

    $customer->refresh();

    expect($customer->fullName())->toBe('Ana De La Cruz')
        ->and($customer->occupation)->toBe('Nurse');
    $this->assertDatabaseHas('customers', ['id' => $customer->id, 'first_name' => 'ana']);
});

it('counts customer and property screens against separate rate budgets', function (): void {
    $this->actingAs(customerActor([...customerPermissions(), PermissionName::ViewAnyProperty]));

    $this->get('/customers')->assertHeader('X-RateLimit-Remaining', '59');
    $this->get('/properties')->assertHeader('X-RateLimit-Remaining', '59');
    $this->get('/customers')->assertHeader('X-RateLimit-Remaining', '58');
});

it('refuses to save over a change made after the form was opened', function (): void {
    $this->actingAs(customerActor());
    $customer = Customer::factory()->create(['occupation' => 'Baker']);
    $url = "/customers/{$customer->uuid}";
    $opened = $customer->updated_at?->toIso8601String();
    $this->travel(1)->minutes();

    $this->put($url, ['occupation' => 'Welder', 'updated_at' => $opened])->assertSessionHasNoErrors();
    $this->putJson($url, ['occupation' => 'Nurse', 'updated_at' => $opened])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('updated_at');
    expect($customer->refresh()->occupation)->toBe('Welder');

    $this->put($url, ['occupation' => 'Nurse', 'updated_at' => $customer->updated_at?->toIso8601String()])
        ->assertSessionHasNoErrors();
    expect($customer->refresh()->occupation)->toBe('Nurse');
});

it('answers the property picker with the new person instead of a redirect', function (): void {
    $this->actingAs(customerActor());

    $response = $this->postJson('/customers', ['first_name' => 'maria', 'last_name' => 'gomez', 'email' => 'maria@example.com', 'cell_phone' => '7135550002'])
        ->assertCreated();

    $customer = Customer::query()->where('email', 'maria@example.com')->sole();
    $response->assertExactJson(['value' => $customer->uuid, 'label' => 'Maria Gomez']);
});
