<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * One-off for an install that already had these permissions, where
 * RolePermissionSeeder deliberately grants nothing. Run it by hand, once:
 * it adds the catalogue matrix to ADMIN and TECHNICAL_SERVICES and removes
 * nothing. DatabaseSeeder does not call it.
 */
class CatalogRoleGrantsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (app(RolePermissionSeeder::class)->catalogGrants() as $role => $permissions) {
            Role::query()
                ->where('name', $role)
                ->where('guard_name', 'web')
                ->first()
                ?->givePermissionTo($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
