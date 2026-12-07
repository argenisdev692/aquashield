<?php

declare(strict_types=1);

use App\Models\Role;
use Database\Seeders\CatalogRoleGrantsSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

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
