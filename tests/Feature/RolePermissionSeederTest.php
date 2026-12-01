<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

it('grants newly introduced permissions to SUPER_ADMIN without restoring stripped ones', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $superAdmin = Role::query()
        ->where('name', 'SUPER_ADMIN')
        ->where('guard_name', 'web')
        ->firstOrFail();

    /*
     * Reproduce an install created before the Campaigns module: its permission
     * rows do not exist at all. A single deliberately removed capability must
     * still survive the re-seed below.
     */
    Permission::query()->where('name', 'like', '%CAMPAIGNS')->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $superAdmin->revokePermissionTo('VIEW_ANY_ROLE');

    $this->seed(RolePermissionSeeder::class);

    $superAdmin->refresh()->load('permissions');

    expect($superAdmin->hasPermissionTo('VIEW_ANY_CAMPAIGNS'))->toBeTrue()
        ->and($superAdmin->hasPermissionTo('VIEW_ANY_ROLE'))->toBeFalse();
});
