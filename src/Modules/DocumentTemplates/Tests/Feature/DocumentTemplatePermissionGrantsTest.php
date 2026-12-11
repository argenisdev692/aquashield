<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\DocumentTemplates\Enums\TemplateAbility;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** @return list<string> */
function documentTemplatePermissionNames(): array
{
    $names = [];

    foreach (TemplateKind::cases() as $kind) {
        foreach (TemplateAbility::cases() as $ability) {
            $names[] = $kind->permission($ability)->value;
        }
    }

    return $names;
}

/** @return list<string> roles holding any template permission */
function documentTemplateRoles(): array
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return Role::query()
        ->whereHas('permissions', fn ($query) => $query->whereIn('name', documentTemplatePermissionNames()))
        ->orderBy('name')
        ->pluck('name')
        ->all();
}

it('gives the templates to the managers, and adjusters their own view, on a fresh install', function (): void {
    $this->seed(RolePermissionSeeder::class);

    expect(documentTemplateRoles())->toBe(['ADMIN', 'PUBLIC_ADJUSTER', 'SUPER_ADMIN']);

    $adjuster = Role::query()->where('name', 'PUBLIC_ADJUSTER')->firstOrFail()->load('permissions');

    // Its template permissions only: other modules grant the adjuster their own.
    expect($adjuster->permissions->pluck('name')->intersect(documentTemplatePermissionNames())->sort()->values()->all())
        ->toBe(['VIEW_ANY_DOCUMENT_TEMPLATE_ADJUSTER', 'VIEW_DOCUMENT_TEMPLATE_ADJUSTER']);

    $admin = Role::query()->where('name', 'ADMIN')->firstOrFail()->load('permissions');

    foreach (documentTemplatePermissionNames() as $name) {
        expect($admin->hasPermissionTo($name))->toBeTrue();
    }
});

it('grants them the same way on an existing install', function (): void {
    $this->seed(RolePermissionSeeder::class);
    Permission::query()->whereIn('name', documentTemplatePermissionNames())->delete();

    $this->seed(RolePermissionSeeder::class);

    expect(documentTemplateRoles())->toBe(['ADMIN', 'PUBLIC_ADJUSTER', 'SUPER_ADMIN']);
});
