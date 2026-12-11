<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

/** @return list<string> */
function esxPermissionNames(): array
{
    // From the enum, so the names the code checks and the names the seeder creates must agree.
    $names = array_filter(PermissionName::userValues(), static fn (string $name): bool => str_ends_with($name, '_ESX_FILE'));
    sort($names);

    return array_values($names);
}

/** @return list<string> the ESX permissions a role holds */
function esxGrantsOf(string $role): array
{
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return Role::query()->where('name', $role)->firstOrFail()->permissions()
        ->whereIn('name', esxPermissionNames())->orderBy('name')->pluck('name')->all();
}

it('creates the eleven ESX permissions', function (): void {
    $this->seed(RolePermissionSeeder::class);

    expect(esxPermissionNames())->toHaveCount(11)
        ->toContain('ASSIGN_ESX_FILE', 'MANAGE_ALL_ESX_FILE', 'EXPORT_ESX_FILE')
        // Every name the code checks exists, as a system permission, in the database.
        ->and(Permission::query()->whereIn('name', esxPermissionNames())->where('is_system', true)->count())->toBe(11);
});

it('gives managers everything and adjusters only their own set, on a fresh install', function (): void {
    $this->seed(RolePermissionSeeder::class);

    expect(esxGrantsOf('SUPER_ADMIN'))->toBe(esxPermissionNames())
        ->and(esxGrantsOf('ADMIN'))->toBe(esxPermissionNames());

    // No assign and no manage-all: those are the only way past the owner limit.
    expect(esxGrantsOf('PUBLIC_ADJUSTER'))->toHaveCount(9)
        ->not->toContain('ASSIGN_ESX_FILE', 'MANAGE_ALL_ESX_FILE');
});

it('grants them the same way on an existing install', function (): void {
    $this->seed(RolePermissionSeeder::class);
    Permission::query()->whereIn('name', esxPermissionNames())->delete();

    $this->seed(RolePermissionSeeder::class);

    expect(esxGrantsOf('ADMIN'))->toBe(esxPermissionNames())
        ->and(esxGrantsOf('PUBLIC_ADJUSTER'))->toHaveCount(9)
        ->and(esxGrantsOf('MANAGER'))->toBe([])
        ->and(esxGrantsOf('TECHNICAL_SERVICES'))->toBe([]);
});

it('does not hand any other role an ESX permission', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $roles = Role::query()
        ->whereHas('permissions', fn ($query) => $query->whereIn('name', esxPermissionNames()))
        ->orderBy('name')
        ->pluck('name')
        ->all();

    expect($roles)->toBe(['ADMIN', 'PUBLIC_ADJUSTER', 'SUPER_ADMIN']);
});
