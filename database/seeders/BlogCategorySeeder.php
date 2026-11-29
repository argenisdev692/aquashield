<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role as SpatieRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Support\BlogCategoryCache;
use RuntimeException;
use Shared\Domain\Enums\Role as RoleName;

class BlogCategorySeeder extends Seeder
{
    /** @var array<string, string> */
    private const array CATEGORIES = [
        'Roofing' => 'roofing',
        'Water Mitigation' => 'water-mitigation',
    ];

    public function run(): void
    {
        $role = SpatieRole::query()
            ->where('name', RoleName::SuperAdmin->value)
            ->where('guard_name', 'web')
            ->first();
        $superAdmin = $role === null
            ? null
            : User::query()->role($role)->oldest('id')->first();

        if ($superAdmin === null) {
            throw new RuntimeException('BlogCategorySeeder requires an existing SUPER_ADMIN user.');
        }

        DB::transaction(function () use ($superAdmin): void {
            foreach (self::CATEGORIES as $name => $slug) {
                // HasUuids handles normal writes. The creation default also covers
                // fresh-install seeders run with model events muted; firstOrNew
                // never applies it to an existing row, so UUIDs stay stable.
                $category = BlogCategory::withTrashed()->firstOrNew(
                    ['blog_category_slug' => $slug],
                    ['uuid' => (string) Str::uuid7()],
                );

                if ($category->trashed()) {
                    $category->restore();
                }

                $category->fill([
                    'blog_category_name' => $name,
                    'blog_category_description' => null,
                    'blog_category_image' => null,
                    'status' => BlogCategory::STATUS_ACTIVE,
                    'user_id' => $superAdmin->id,
                ])->save();
            }
        });

        BlogCategoryCache::flush();
    }
}
