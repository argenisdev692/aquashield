<?php

declare(strict_types=1);

namespace Modules\Post\Tests\Support;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Domain\Enums\Role as RoleName;
use Spatie\Permission\PermissionRegistrar;

final class PostTestFixtures
{
    /** @return list<string> */
    public static function permissions(): array
    {
        return [
            PermissionName::ViewAnyPost->value,
            PermissionName::ViewPost->value,
            PermissionName::CreatePost->value,
            PermissionName::UpdatePost->value,
            PermissionName::DeletePost->value,
            PermissionName::RestorePost->value,
            PermissionName::BulkDeletePost->value,
            PermissionName::BulkRestorePost->value,
        ];
    }

    public static function superAdmin(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::permissions() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $role = Role::firstOrCreate(['name' => RoleName::SuperAdmin->value, 'guard_name' => 'web']);
        $role->syncPermissions(Permission::where('guard_name', 'web')->get());

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
