<?php

declare(strict_types=1);

use App\Models\Role;
use Database\Seeders\CatalogRoleGrantsSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Domain\Enums\Role as RoleName;

uses(RefreshDatabase::class);

/** @return list<string> */
function portfolioModulePermissionNames(): array
{
    return array_values(array_map(
        static fn (PermissionName $permission): string => $permission->value,
        array_filter(
            PermissionName::cases(),
            static fn (PermissionName $permission): bool => preg_match('/_(PORTFOLIO|PROJECT_TYPE)$/', $permission->value) === 1,
        ),
    ));
}

it('gives SUPER_ADMIN every portfolio and project type permission on a fresh install', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $superAdmin = Role::query()->where('name', RoleName::SuperAdmin->value)->where('guard_name', 'web')->firstOrFail();

    expect(portfolioModulePermissionNames())->toHaveCount(16);

    foreach (portfolioModulePermissionNames() as $name) {
        expect($superAdmin->hasPermissionTo($name))->toBeTrue("SUPER_ADMIN lacks {$name}");
    }
});

it('gives no other role any portfolio or project type permission', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $others = Role::query()
        ->where('guard_name', 'web')
        ->where('name', '!=', RoleName::SuperAdmin->value)
        ->with('permissions')
        ->get();

    expect($others)->not->toBeEmpty();

    foreach ($others as $role) {
        $held = array_values(array_intersect(portfolioModulePermissionNames(), $role->permissions->pluck('name')->all()));

        expect($held)->toBe([], "{$role->name} must not hold portfolio permissions");
    }
});

it('does not hand them to ADMIN on a re-seed or through the catalogue one-off', function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(RolePermissionSeeder::class);
    $this->seed(CatalogRoleGrantsSeeder::class);

    $admin = Role::query()->where('name', RoleName::Admin->value)->where('guard_name', 'web')->firstOrFail();

    foreach (portfolioModulePermissionNames() as $name) {
        expect($admin->hasPermissionTo($name))->toBeFalse("ADMIN must not hold {$name}");
    }
});
