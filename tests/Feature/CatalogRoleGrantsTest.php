<?php

declare(strict_types=1);

use App\Models\Role;
use Database\Seeders\CatalogRoleGrantsSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Shared\Domain\Enums\Permission;

uses(RefreshDatabase::class);

function catalogRole(string $name): Role
{
    return Role::query()->where('name', $name)->where('guard_name', 'web')->firstOrFail()->load('permissions');
}

it('lets ADMIN manage the catalogues and the inspector only read them on a fresh install', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $admin = catalogRole('ADMIN');
    $inspector = catalogRole('TECHNICAL_SERVICES');

    foreach (['INSURANCE_COMPANY', 'TYPE_DAMAGE', 'SERVICE_CATEGORY', 'ZONE', 'CLAIM_STATU'] as $module) {
        expect($admin->hasPermissionTo("BULK_DELETE_{$module}"))->toBeTrue()
            ->and($admin->hasPermissionTo("EXPORT_{$module}"))->toBeFalse()
            ->and($inspector->hasPermissionTo("VIEW_ANY_{$module}"))->toBeTrue()
            ->and($inspector->hasPermissionTo("CREATE_{$module}"))->toBeFalse()
            ->and($inspector->hasPermissionTo("DELETE_{$module}"))->toBeFalse();
    }

    // Administration only: the inspector does not read the price groups or mailboxes.
    foreach (['CATEGORY_PRODUCT', 'EMAIL_DATA'] as $module) {
        expect($admin->hasPermissionTo("BULK_DELETE_{$module}"))->toBeTrue()
            ->and($inspector->hasPermissionTo("VIEW_ANY_{$module}"))->toBeFalse();
    }

    expect($inspector->hasPermissionTo('CREATE_CLAIM'))->toBeTrue()
        ->and($inspector->hasPermissionTo('UPDATE_SCOPE_SHEET'))->toBeTrue()
        ->and($inspector->hasPermissionTo('DELETE_CLAIM'))->toBeFalse()
        ->and($inspector->hasPermissionTo('EXPORT_CLAIM'))->toBeFalse()
        ->and($inspector->hasPermissionTo('VIEW_ANY_USER'))->toBeFalse();
});

it('never restores a removed grant on re-seed, and grants again only through the one-off', function (): void {
    $this->seed(RolePermissionSeeder::class);
    catalogRole('TECHNICAL_SERVICES')->revokePermissionTo('VIEW_ANY_TYPE_DAMAGE');

    $this->seed(RolePermissionSeeder::class);
    expect(catalogRole('TECHNICAL_SERVICES')->hasPermissionTo('VIEW_ANY_TYPE_DAMAGE'))->toBeFalse();

    $this->seed(CatalogRoleGrantsSeeder::class);
    expect(catalogRole('TECHNICAL_SERVICES')->hasPermissionTo('VIEW_ANY_TYPE_DAMAGE'))->toBeTrue();
});

it('lets MANAGER sign off estimates on every claim, and gives the claim screens to no one new', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $manager = catalogRole('MANAGER');
    $inspector = catalogRole('TECHNICAL_SERVICES');

    // The author never approves their own estimate, so the approver has to reach other people's claims.
    expect($manager->hasPermissionTo('APPROVE_ESTIMATE'))->toBeTrue()
        ->and($manager->hasPermissionTo('MANAGE_ALL_CLAIM'))->toBeTrue()
        ->and($manager->hasPermissionTo('VIEW_ANY_ESTIMATE'))->toBeTrue()
        ->and($manager->hasPermissionTo('EXPORT_ESTIMATE'))->toBeTrue()
        ->and($manager->hasPermissionTo('DELETE_ESTIMATE'))->toBeFalse()
        ->and($manager->hasPermissionTo('VIEW_ANY_CLAIM'))->toBeFalse()
        ->and($inspector->hasPermissionTo('APPROVE_ESTIMATE'))->toBeFalse()
        ->and($inspector->hasPermissionTo('MANAGE_ALL_CLAIM'))->toBeFalse()
        ->and($inspector->hasPermissionTo('UPDATE_ESTIMATE'))->toBeTrue();
});

it('gives the invoices to ADMIN only, and again through the one-off to an existing install', function (): void {
    $this->seed(RolePermissionSeeder::class);
    $invoiceRights = array_values(array_filter(
        array_map(static fn (Permission $permission): string => $permission->value, Permission::cases()),
        static fn (string $name): bool => str_ends_with($name, '_INVOICE'),
    ));

    expect($invoiceRights)->toHaveCount(9)
        ->and(catalogRole('ADMIN')->hasAllPermissions($invoiceRights))->toBeTrue()
        ->and(catalogRole('SUPER_ADMIN')->hasAllPermissions($invoiceRights))->toBeTrue()
        ->and(catalogRole('MANAGER')->hasAnyPermission($invoiceRights))->toBeFalse()
        ->and(catalogRole('TECHNICAL_SERVICES')->hasAnyPermission($invoiceRights))->toBeFalse();

    catalogRole('ADMIN')->revokePermissionTo($invoiceRights);
    $this->seed(CatalogRoleGrantsSeeder::class);

    expect(catalogRole('ADMIN')->hasAllPermissions($invoiceRights))->toBeTrue();
});
