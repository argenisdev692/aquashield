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

it('does not seed SEO or MODEL_AI and removes them, with their grants, from an older install', function (): void {
    $this->seed(RolePermissionSeeder::class);

    expect(Permission::query()->where('name', 'like', '%_SEO')->orWhere('name', 'like', '%_MODEL_AI')->count())->toBe(0);

    $kept = Permission::query()->count();
    $superAdmin = Role::query()->where('name', 'SUPER_ADMIN')->where('guard_name', 'web')->firstOrFail();

    foreach (['VIEW_ANY_SEO', 'EXPORT_MODEL_AI'] as $name) {
        $superAdmin->givePermissionTo(Permission::query()->create(['name' => $name, 'guard_name' => 'web']));
    }

    (require database_path('migrations/2026_12_05_000000_remove_seo_and_model_ai_permissions.php'))->up();

    expect(Permission::query()->count())->toBe($kept)
        ->and($superAdmin->fresh()->permissions->pluck('name'))->not->toContain('VIEW_ANY_SEO')
        ->not->toContain('EXPORT_MODEL_AI');
});
