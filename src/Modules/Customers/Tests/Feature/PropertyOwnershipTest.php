<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Modules\Customers\Actions\DeleteCustomersAction;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * "A property always has at least one active owner" — the rule that is the
 * reason Customer and Property are one module. Every path that can break it
 * is exercised here: create, link, unlink, delete, restore.
 */
function ownershipActor(): User
{
    $user = User::factory()->create();

    foreach (PermissionName::cases() as $permission) {
        if (preg_match('/_(CUSTOMER|PROPERTY)$/', $permission->value) === 1) {
            Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
            $user->givePermissionTo($permission->value);
        }
    }

    return $user;
}

/**
 * @param array<string, PropertyRole> $people name => role
 * @return array{0: Property, 1: array<string, Customer>}
 */
function ownershipProperty(array $people): array
{
    $property = Property::factory()->create();
    $customers = [];

    foreach ($people as $name => $role) {
        $customers[$name] = Customer::factory()->create(['first_name' => $name]);
        CustomerProperty::link($customers[$name]->id, $property->id, $role);
    }

    return [$property, $customers];
}

function ownershipRole(Property $property, Customer $customer): ?PropertyRole
{
    return CustomerProperty::query()
        ->where('property_id', $property->id)
        ->where('customer_id', $customer->id)
        ->first()?->role;
}

beforeEach(function (): void {
    $this->actingAs(ownershipActor());
});

it('puts a customer on a property, and the same call changes its role afterwards', function (): void {
    [$property, ['owner' => $owner]] = ownershipProperty(['owner' => PropertyRole::Owner]);
    $newcomer = Customer::factory()->create();

    $this->put("/properties/{$property->uuid}/customers/{$newcomer->uuid}", ['role' => 'co-owner'])->assertRedirect();
    expect(ownershipRole($property, $newcomer))->toBe(PropertyRole::CoOwner);

    $this->put("/properties/{$property->uuid}/customers/{$newcomer->uuid}", ['role' => 'additional-signer'])->assertRedirect();
    expect(ownershipRole($property, $newcomer))->toBe(PropertyRole::AdditionalSigner)
        ->and(CustomerProperty::query()->where('property_id', $property->id)->count())->toBe(2)
        ->and(ownershipRole($property, $owner))->toBe(PropertyRole::Owner);
});

it('answers 404 for a property or customer that is unknown or deleted, and 422 for a bad role', function (): void {
    [$property] = ownershipProperty(['owner' => PropertyRole::Owner]);
    $gone = Customer::factory()->create();
    $gone->delete();
    $unknown = '0198f000-0000-7000-8000-000000000000';
    $someone = Customer::factory()->create();

    $this->putJson("/properties/{$property->uuid}/customers/{$unknown}", ['role' => 'owner'])->assertNotFound();
    $this->putJson("/properties/{$property->uuid}/customers/{$gone->uuid}", ['role' => 'owner'])->assertNotFound();
    $this->putJson("/properties/{$unknown}/customers/{$someone->uuid}", ['role' => 'owner'])->assertNotFound();
    $this->putJson("/properties/{$property->uuid}/customers/{$someone->uuid}", ['role' => 'landlord'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');
    $this->putJson("/properties/{$property->uuid}/customers/{$someone->uuid}", [])->assertUnprocessable();

    expect(CustomerProperty::query()->count())->toBe(1);
});

it('refuses to demote the last owner and leaves the role untouched', function (): void {
    [$property, ['owner' => $owner]] = ownershipProperty(['owner' => PropertyRole::Owner]);

    $this->putJson("/properties/{$property->uuid}/customers/{$owner->uuid}", ['role' => 'co-owner'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    expect(ownershipRole($property, $owner))->toBe(PropertyRole::Owner);
});

it('allows a demotion or a removal while another active owner remains', function (): void {
    [$property, ['a' => $a, 'b' => $b, 'signer' => $signer]] = ownershipProperty([
        'a' => PropertyRole::Owner,
        'b' => PropertyRole::Owner,
        'signer' => PropertyRole::AdditionalSigner,
    ]);

    $this->put("/properties/{$property->uuid}/customers/{$a->uuid}", ['role' => 'co-owner'])->assertRedirect();
    $this->delete("/properties/{$property->uuid}/customers/{$signer->uuid}")->assertRedirect();

    expect(ownershipRole($property, $a))->toBe(PropertyRole::CoOwner)
        ->and(ownershipRole($property, $signer))->toBeNull()
        ->and(ownershipRole($property, $b))->toBe(PropertyRole::Owner);
});

it('refuses to remove the last owner, and 404s for a customer who is not on the property', function (): void {
    [$property, ['owner' => $owner, 'co' => $co]] = ownershipProperty([
        'owner' => PropertyRole::Owner,
        'co' => PropertyRole::CoOwner,
    ]);
    $outsider = Customer::factory()->create();

    $this->deleteJson("/properties/{$property->uuid}/customers/{$owner->uuid}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('customer_uuid');
    $this->deleteJson("/properties/{$property->uuid}/customers/{$outsider->uuid}")->assertNotFound();

    // A co-owner is not an owner: removing the co-owner is fine, the owner stays.
    $this->delete("/properties/{$property->uuid}/customers/{$co->uuid}")->assertRedirect();

    expect(ownershipRole($property, $owner))->toBe(PropertyRole::Owner)
        ->and(CustomerProperty::query()->count())->toBe(1);
});

it('does not count a deleted owner as an owner', function (): void {
    [$property, ['a' => $a, 'b' => $b]] = ownershipProperty(['a' => PropertyRole::Owner, 'b' => PropertyRole::Owner]);

    $this->delete("/customers/{$a->uuid}")->assertRedirect();

    // `a` is gone, so `b` is the only active owner left.
    $this->deleteJson("/properties/{$property->uuid}/customers/{$b->uuid}")->assertUnprocessable();
    $this->putJson("/properties/{$property->uuid}/customers/{$b->uuid}", ['role' => 'co-owner'])->assertUnprocessable();
    expect(ownershipRole($property, $b))->toBe(PropertyRole::Owner);
});

it('refuses to delete a customer who is the last owner of a property', function (): void {
    [$property, ['owner' => $owner]] = ownershipProperty(['owner' => PropertyRole::Owner]);

    $this->deleteJson("/customers/{$owner->uuid}")->assertUnprocessable()->assertJsonValidationErrors('uuids');

    expect(Customer::query()->count())->toBe(1)->and(ownershipRole($property, $owner))->toBe(PropertyRole::Owner);
});

it('deletes a customer who is a co-owner, a signer, or an owner next to another owner', function (): void {
    [, ['owner' => $owner, 'co' => $co, 'signer' => $signer, 'second' => $second]] = ownershipProperty([
        'owner' => PropertyRole::Owner,
        'second' => PropertyRole::Owner,
        'co' => PropertyRole::CoOwner,
        'signer' => PropertyRole::AdditionalSigner,
    ]);

    $this->delete("/customers/{$co->uuid}")->assertRedirect();
    $this->delete("/customers/{$signer->uuid}")->assertRedirect();
    $this->delete("/customers/{$owner->uuid}")->assertRedirect();

    expect(Customer::query()->pluck('id')->all())->toBe([$second->id]);
});

it('refuses a whole bulk delete when any one customer is the last owner, deleting nothing', function (): void {
    [, ['sole' => $sole]] = ownershipProperty(['sole' => PropertyRole::Owner]);
    $free = Customer::factory()->create();

    $this->postJson('/customers/bulk-delete', ['uuids' => [$free->uuid, $sole->uuid]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');

    expect(Customer::query()->count())->toBe(2);
});

it('refuses to delete every owner of one property in one request, though each has a partner', function (): void {
    [$property, ['a' => $a, 'b' => $b]] = ownershipProperty(['a' => PropertyRole::Owner, 'b' => PropertyRole::Owner]);

    $this->postJson('/customers/bulk-delete', ['uuids' => [$a->uuid, $b->uuid]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');
    expect(Customer::query()->count())->toBe(2);

    $this->post('/customers/bulk-delete', ['uuids' => [$a->uuid]])->assertRedirect();
    expect(Customer::query()->pluck('id')->all())->toBe([$b->id])->and(ownershipRole($property, $b))->toBe(PropertyRole::Owner);
});

it('counts how many properties block a delete', function (): void {
    [, ['owner' => $owner]] = ownershipProperty(['owner' => PropertyRole::Owner]);
    $second = Property::factory()->create();
    CustomerProperty::link($owner->id, $second->id, PropertyRole::Owner);

    $this->postJson('/customers/bulk-delete', ['uuids' => [$owner->uuid]])
        ->assertUnprocessable()
        ->assertJsonPath('errors.uuids.0', '2 properties would be left without an owner. Add another owner to each first.');
});

it('does not block deleting the owner of a property that is itself deleted, and refuses to bring it back ownerless', function (): void {
    [$property, ['owner' => $owner]] = ownershipProperty(['owner' => PropertyRole::Owner]);

    $this->delete("/properties/{$property->uuid}")->assertRedirect();
    $this->delete("/customers/{$owner->uuid}")->assertRedirect();

    $this->patchJson("/properties/{$property->uuid}/restore")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');
    expect(Property::onlyTrashed()->count())->toBe(1);

    // Once its owner is back, so is the property.
    $this->patch("/customers/{$owner->uuid}/restore")->assertRedirect();
    $this->patch("/properties/{$property->uuid}/restore")->assertRedirect();
    expect(Property::query()->count())->toBe(1);
});

it('keeps the links of a deleted customer, so a restored one is where it was', function (): void {
    [$property, ['owner' => $owner, 'co' => $co]] = ownershipProperty([
        'owner' => PropertyRole::Owner,
        'co' => PropertyRole::CoOwner,
    ]);

    $this->delete("/customers/{$co->uuid}")->assertRedirect();
    $this->get("/properties/{$property->uuid}")->assertInertia(
        fn ($page) => $page->has('property.customers', 1)->where('property.customers.0.customer_uuid', $owner->uuid),
    );

    $this->patch("/customers/{$co->uuid}/restore")->assertRedirect();
    expect(ownershipRole($property, $co))->toBe(PropertyRole::CoOwner);
    $this->get("/properties/{$property->uuid}")->assertInertia(fn ($page) => $page->has('property.customers', 2));
});

it('lists a customer\'s properties with the role held on each, active ones only', function (): void {
    $customer = Customer::factory()->create();
    $mine = Property::factory()->create(['address' => '1 Mine St']);
    $shared = Property::factory()->create(['address' => '2 Shared St']);
    $gone = Property::factory()->create(['address' => '3 Gone St']);
    CustomerProperty::link($customer->id, $mine->id, PropertyRole::Owner);
    CustomerProperty::link($customer->id, $shared->id, PropertyRole::AdditionalSigner);
    CustomerProperty::link($customer->id, $gone->id, PropertyRole::Owner);
    $gone->delete();

    Sanctum::actingAs(ownershipActor());

    $this->getJson("/api/customers/{$customer->uuid}")->assertOk()
        ->assertJsonCount(2, 'properties')
        ->assertJsonFragment(['address' => '2 Shared St', 'role' => 'additional-signer', 'role_label' => 'Additional signer'])
        ->assertJsonMissing(['address' => '3 Gone St']);
});

it('audits a role change by role only', function (): void {
    [$property, ['a' => $a]] = ownershipProperty(['a' => PropertyRole::Owner, 'b' => PropertyRole::Owner]);

    $this->put("/properties/{$property->uuid}/customers/{$a->uuid}", ['role' => 'co-owner'])->assertRedirect();

    $entry = Activity::query()->where('log_name', 'customer_property')->where('description', 'updated')->sole();

    expect($entry->attribute_changes['attributes'])->toBe(['role' => 'co-owner'])
        ->and($entry->attribute_changes['old'])->toBe(['role' => 'owner']);
});

it('names the customer and the property on every link audit entry, including the one for a removed link', function (): void {
    [$property, ['a' => $a, 'b' => $b]] = ownershipProperty(['a' => PropertyRole::Owner, 'b' => PropertyRole::CoOwner]);
    $newcomer = Customer::factory()->create(['email' => 'newcomer.secret@example.com']);

    $this->put("/properties/{$property->uuid}/customers/{$newcomer->uuid}", ['role' => 'additional-signer'])->assertRedirect();
    $this->put("/properties/{$property->uuid}/customers/{$b->uuid}", ['role' => 'owner'])->assertRedirect();
    // The hand-over moved the previous owner to the co-owner's place; take them off.
    $this->delete("/properties/{$property->uuid}/customers/{$a->uuid}")->assertRedirect();

    // The link row is hard-deleted, so the entry must carry the identifiers itself.
    $removed = Activity::query()->where('log_name', 'customer_property')->where('description', 'deleted')->sole();
    expect($removed->getProperty('customer_uuid'))->toBe($a->uuid)
        ->and($removed->getProperty('property_uuid'))->toBe($property->uuid);

    $added = Activity::query()->where('log_name', 'customer_property')->where('description', 'created')->get()
        ->first(fn (Activity $entry): bool => $entry->getProperty('customer_uuid') === $newcomer->uuid);
    expect($added?->getProperty('property_uuid'))->toBe($property->uuid)
        ->and($added->attribute_changes['attributes'])->toBe(['role' => 'additional-signer']);

    $entries = Activity::query()->where('log_name', 'customer_property')->get();
    expect($entries)->not->toBeEmpty()
        ->and($entries->every(fn (Activity $entry): bool => is_string($entry->getProperty('customer_uuid')) && is_string($entry->getProperty('property_uuid'))))->toBeTrue()
        ->and($entries->contains(fn (Activity $entry): bool => $entry->getProperty('customer_uuid') === $a->uuid))->toBeTrue()
        // Identifiers only: no name, e-mail or address.
        ->and(json_encode($entries->map->only(['properties', 'attribute_changes'])->all(), JSON_THROW_ON_ERROR))
        ->not->toContain('newcomer.secret')->not->toContain($property->address);
});

it('holds the rule at the action boundary, not only at the form', function (): void {
    [, ['owner' => $owner]] = ownershipProperty(['owner' => PropertyRole::Owner]);

    // Called directly, as a job or a command would: the form is not involved.
    expect(fn () => app(DeleteCustomersAction::class)->execute([$owner->uuid]))
        ->toThrow(ValidationException::class);
    expect(Customer::query()->count())->toBe(1);
});

it('keeps one co-owner and one additional signer, so three people at most', function (): void {
    [$property, ['partner' => $partner]] = ownershipProperty([
        'owner' => PropertyRole::Owner,
        'partner' => PropertyRole::CoOwner,
    ]);
    $newcomer = Customer::factory()->create();

    $this->putJson("/properties/{$property->uuid}/customers/{$newcomer->uuid}", ['role' => 'co-owner'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    expect(ownershipRole($property, $newcomer))->toBeNull()
        ->and(ownershipRole($property, $partner))->toBe(PropertyRole::CoOwner);
});

it('hands the owner place over and keeps the previous owner on the property', function (
    ?PropertyRole $newcomerHolds,
    PropertyRole $previousOwnerGets,
): void {
    $people = ['owner' => PropertyRole::Owner];

    if ($newcomerHolds !== null) {
        $people['next'] = $newcomerHolds;
    }

    [$property, $customers] = ownershipProperty($people);
    $next = $customers['next'] ?? Customer::factory()->create();

    $this->put("/properties/{$property->uuid}/customers/{$next->uuid}", ['role' => 'owner'])->assertRedirect();

    expect(ownershipRole($property, $next))->toBe(PropertyRole::Owner)
        ->and(ownershipRole($property, $customers['owner']))->toBe($previousOwnerGets);
})->with([
    'a new person: the previous owner becomes co-owner' => [null, PropertyRole::CoOwner],
    'the co-owner: the two swap' => [PropertyRole::CoOwner, PropertyRole::CoOwner],
    'the additional signer: the two swap' => [PropertyRole::AdditionalSigner, PropertyRole::AdditionalSigner],
]);

it('refuses a fourth person arriving as owner', function (): void {
    [$property, ['owner' => $owner]] = ownershipProperty([
        'owner' => PropertyRole::Owner,
        'partner' => PropertyRole::CoOwner,
        'signer' => PropertyRole::AdditionalSigner,
    ]);
    $fourth = Customer::factory()->create();

    $this->putJson("/properties/{$property->uuid}/customers/{$fourth->uuid}", ['role' => 'owner'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('role');

    expect(ownershipRole($property, $owner))->toBe(PropertyRole::Owner)
        ->and(CustomerProperty::query()->where('property_id', $property->id)->count())->toBe(3);
});

it('gives the place of a deleted customer to somebody else, and restores them without it', function (): void {
    [$property, ['partner' => $partner]] = ownershipProperty([
        'owner' => PropertyRole::Owner,
        'partner' => PropertyRole::CoOwner,
    ]);
    $this->delete("/customers/{$partner->uuid}")->assertRedirect();
    $replacement = Customer::factory()->create();

    $this->put("/properties/{$property->uuid}/customers/{$replacement->uuid}", ['role' => 'co-owner'])->assertRedirect();
    $this->patch("/customers/{$partner->uuid}/restore")->assertRedirect();

    expect(ownershipRole($property, $replacement))->toBe(PropertyRole::CoOwner)
        ->and(ownershipRole($property, $partner))->toBeNull();
});

it('never lets a link be mass assigned', function (): void {
    (new CustomerProperty)->fill(['customer_id' => 1, 'property_id' => 1, 'role' => 'owner']);
})->throws(MassAssignmentException::class);

it('explains how to bring back a property whose owner lost their e-mail to someone else', function (): void {
    [$property, ['owner' => $owner]] = ownershipProperty(['owner' => PropertyRole::Owner]);
    $this->delete("/properties/{$property->uuid}")->assertRedirect();
    $this->delete("/customers/{$owner->uuid}")->assertRedirect();
    $heir = Customer::factory()->create(['email' => $owner->email]);

    $this->patchJson("/customers/{$owner->uuid}/restore")->assertUnprocessable();
    $this->patchJson("/properties/{$property->uuid}/restore")
        ->assertUnprocessable()
        ->assertJsonPath('errors.uuids.0', 'A property cannot return without an owner. Restore its owner first. If another customer now uses the owner\'s e-mail, change that e-mail before restoring.');

    // The path the message describes works.
    $this->put("/customers/{$heir->uuid}", ['email' => 'heir@example.test'])->assertRedirect();
    $this->patch("/customers/{$owner->uuid}/restore")->assertRedirect();
    $this->patch("/properties/{$property->uuid}/restore")->assertRedirect();
    expect(Property::query()->count())->toBe(1);
});
