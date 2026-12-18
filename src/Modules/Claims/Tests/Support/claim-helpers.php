<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Modules\TypeDamages\Models\TypeDamage;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Domain\Enums\Role as RoleName;

/* Shared by the claim tests: parallel runs load one test file per process. */

/** @return list<PermissionName> */
function claimPermissions(bool $manager): array
{
    $mine = [
        PermissionName::ViewAnyClaim, PermissionName::ViewClaim,
        PermissionName::CreateClaim, PermissionName::UpdateClaim,
    ];

    return $manager ? [
        ...$mine,
        PermissionName::DeleteClaim, PermissionName::RestoreClaim, PermissionName::BulkDeleteClaim,
        PermissionName::BulkRestoreClaim, PermissionName::ExportClaim, PermissionName::ManageAllClaim,
    ] : $mine;
}

/** @param list<PermissionName> $permissions */
function claimUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

function userInRole(RoleName $role, array $attributes = []): User
{
    Role::query()->firstOrCreate(['name' => $role->value, 'guard_name' => 'web']);
    $user = User::factory()->create($attributes);
    $user->assignRole($role->value);

    return $user;
}

/** @return array{0: Property, 1: Customer} a property and its owner */
function claimedHome(array $customer = []): array
{
    $property = Property::factory()->create();
    $owner = Customer::factory()->create($customer);
    CustomerProperty::link($owner->id, $property->id, PropertyRole::Owner);

    return [$property, $owner];
}

/**
 * The smallest valid claim on an existing property and customer.
 *
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function claimPayload(array $overrides = []): array
{
    [$property, $owner] = claimedHome();

    return [
        'claim_internal_id' => 'AQ-'.fake()->unique()->numerify('######'),
        'policy_number' => 'POL-100',
        'type_damage_uuid' => TypeDamage::factory()->create()->uuid,
        'claim_status_uuid' => ClaimStatus::factory()->create()->uuid,
        'property_uuid' => $property->uuid,
        'customer_uuid' => $owner->uuid,
        ...$overrides,
    ];
}

/** @return array<string, string> */
function newClaimant(array $overrides = []): array
{
    return [
        'first_name' => 'maria',
        'last_name' => 'lopez',
        'email' => 'Maria.Lopez@example.com',
        'cell_phone' => '(713) 555-0142',
        ...$overrides,
    ];
}
