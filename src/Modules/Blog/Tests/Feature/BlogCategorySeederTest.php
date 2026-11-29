<?php

declare(strict_types=1);

use App\Models\Role as SpatieRole;
use App\Models\User;
use Database\Seeders\BlogCategorySeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Blog\Models\BlogCategory;
use Ramsey\Uuid\Uuid as RamseyUuid;
use Shared\Domain\Enums\Role as RoleName;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function blogCategorySuperAdmin(): User
{
    $role = SpatieRole::query()->firstOrCreate([
        'name' => RoleName::SuperAdmin->value,
        'guard_name' => 'web',
    ]);
    $admin = User::factory()->create();
    $admin->assignRole($role);

    return $admin;
}

it('seeds Roofing and Water Mitigation on a cold database with model events muted', function (): void {
    $admin = blogCategorySuperAdmin();
    expect(BlogCategory::query()->count())->toBe(0);

    Model::withoutEvents(fn () => $this->seed(BlogCategorySeeder::class));

    $categories = BlogCategory::query()->orderBy('blog_category_name')->get();
    expect($categories)->toHaveCount(2)
        ->and($categories->pluck('blog_category_name')->all())
        ->toBe(['Roofing', 'Water Mitigation'])
        ->and($categories->pluck('blog_category_slug')->all())
        ->toBe(['roofing', 'water-mitigation']);

    foreach ($categories as $category) {
        expect($category->user_id)->toBe($admin->id)
            ->and($category->blog_category_image)->toBeNull()
            ->and($category->blog_category_description)->toBeNull()
            ->and($category->status)->toBe(BlogCategory::STATUS_ACTIVE)
            ->and(RamseyUuid::fromString($category->uuid)->getVersion())->toBe(7);
    }
});

it('is idempotent and keeps UUIDs stable across re-runs', function (): void {
    blogCategorySuperAdmin();
    Model::withoutEvents(fn () => $this->seed(BlogCategorySeeder::class));
    $before = BlogCategory::query()->pluck('uuid', 'blog_category_slug')->all();

    Model::withoutEvents(fn () => $this->seed(BlogCategorySeeder::class));
    $after = BlogCategory::query()->pluck('uuid', 'blog_category_slug')->all();

    expect($after)->toBe($before)
        ->and(BlogCategory::query()->count())->toBe(2);
});

it('restores canonical values and the SUPER_ADMIN owner without changing UUIDs', function (): void {
    $admin = blogCategorySuperAdmin();
    $this->seed(BlogCategorySeeder::class);
    $category = BlogCategory::query()->where('blog_category_slug', 'roofing')->sole();
    $uuid = $category->uuid;

    $category->forceFill([
        'blog_category_name' => 'Drifted',
        'blog_category_description' => 'Drifted',
        'blog_category_image' => 'blog-categories/drifted.webp',
        'status' => BlogCategory::STATUS_SUSPENDED,
        'user_id' => null,
    ])->saveQuietly();

    $this->seed(BlogCategorySeeder::class);
    $category->refresh();

    expect($category->uuid)->toBe($uuid)
        ->and($category->blog_category_name)->toBe('Roofing')
        ->and($category->blog_category_description)->toBeNull()
        ->and($category->blog_category_image)->toBeNull()
        ->and($category->status)->toBe(BlogCategory::STATUS_ACTIVE)
        ->and($category->user_id)->toBe($admin->id);
});

it('restores a soft-deleted canonical category instead of colliding on its slug', function (): void {
    blogCategorySuperAdmin();
    $this->seed(BlogCategorySeeder::class);
    $category = BlogCategory::query()->where('blog_category_slug', 'roofing')->sole();
    $uuid = $category->uuid;
    $category->delete();

    $this->seed(BlogCategorySeeder::class);
    $category->refresh();

    expect($category->uuid)->toBe($uuid)
        ->and($category->deleted_at)->toBeNull()
        ->and($category->status)->toBe(BlogCategory::STATUS_ACTIVE);
});

it('fails loudly when no SUPER_ADMIN exists even if other users do', function (): void {
    User::factory()->create();

    expect(fn () => $this->seed(BlogCategorySeeder::class))
        ->toThrow(RuntimeException::class, 'BlogCategorySeeder requires an existing SUPER_ADMIN user.');
    expect(BlogCategory::query()->count())->toBe(0);
});
