<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Providers\BlogServiceProvider;
use Modules\Blog\Support\BlogCategoryPermissions;
use Modules\Users\Enums\UserStatus;
use Ramsey\Uuid\Uuid as RamseyUuid;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    if (! app()->providerIsLoaded(BlogServiceProvider::class)) {
        app()->register(BlogServiceProvider::class);
    }

    Cache::flush();
});

function blogCategoryApiActor(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    Sanctum::actingAs($user);

    return $user;
}

it('rejects unauthenticated management requests with 401', function (): void {
    $this->getJson('/api/blog-categories')->assertUnauthorized();
    $this->postJson('/api/blog-categories', [])->assertUnauthorized();
});

it('forbids authenticated users without the singular route permission before validation', function (): void {
    blogCategoryApiActor([]);
    $category = BlogCategory::factory()->create();

    $this->getJson('/api/blog-categories')->assertForbidden();
    $this->getJson("/api/blog-categories/{$category->uuid}")->assertForbidden();
    $this->postJson('/api/blog-categories', [])->assertForbidden();
});

it('does not accept the obsolete plural permission names', function (): void {
    blogCategoryApiActor(['VIEW_ANY_BLOG_CATEGORIES']);

    $this->getJson('/api/blog-categories')->assertForbidden();
});

it('creates a category with a generated slug, UUIDv7 and the authenticated owner', function (): void {
    $actor = blogCategoryApiActor([BlogCategoryPermissions::Create]);

    $response = $this->postJson('/api/blog-categories', [
        'blog_category_name' => 'Water Mitigation',
        'blog_category_description' => 'Drying and restoration',
    ])->assertCreated()
        ->assertJsonPath('data.blog_category_name', 'Water Mitigation')
        ->assertJsonPath('data.blog_category_slug', 'water-mitigation')
        ->assertJsonPath('data.status', 'active')
        ->assertJsonPath('data.deleted_at', null)
        ->assertJsonPath('data.created_by', trim($actor->first_name.' '.$actor->last_name))
        ->assertJsonMissingPath('data.id')
        ->assertJsonMissingPath('data.user_id');

    $uuid = $response->json('data.uuid');
    expect(RamseyUuid::fromString($uuid)->getVersion())->toBe(7);
    $this->assertDatabaseHas('blog_categories', [
        'uuid' => $uuid,
        'user_id' => $actor->id,
        'blog_category_slug' => 'water-mitigation',
    ]);
});

it('shows a category by UUID without numeric identifiers', function (): void {
    blogCategoryApiActor([BlogCategoryPermissions::View]);
    $category = BlogCategory::factory()->create();

    $this->getJson("/api/blog-categories/{$category->uuid}")
        ->assertOk()
        ->assertJsonPath('data.uuid', $category->uuid)
        ->assertJsonMissingPath('data.id')
        ->assertJsonMissingPath('data.user_id');

    $this->getJson('/api/blog-categories/not-a-uuid')->assertNotFound();
    $this->getJson('/api/blog-categories/018f0f4e-7b6a-7cc2-8a4e-9d0f6f52d111')->assertNotFound();
});

it('filters, sorts and paginates admin lists through allowlists', function (): void {
    blogCategoryApiActor([BlogCategoryPermissions::ViewAny]);
    BlogCategory::factory()->create(['blog_category_name' => 'Alpha', 'status' => 'active']);
    BlogCategory::factory()->create(['blog_category_name' => 'Beta', 'status' => 'suspended']);
    BlogCategory::factory()->create(['blog_category_name' => 'Gamma', 'status' => 'active']);
    BlogCategory::factory()->create(['blog_category_name' => 'Delta', 'status' => 'active'])->delete();

    $this->getJson('/api/blog-categories?status=active&sort=blog_category_name&per_page=1&page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.blog_category_name', 'Gamma')
        ->assertJsonPath('current_page', 2)
        ->assertJsonPath('per_page', 1)
        ->assertJsonPath('total', 2);

    $this->getJson('/api/blog-categories?search=Beta')
        ->assertOk()
        ->assertJsonPath('data.0.blog_category_name', 'Beta')
        ->assertJsonCount(1, 'data');

    $this->getJson('/api/blog-categories?trashed=1')
        ->assertOk()
        ->assertJsonPath('data.0.blog_category_name', 'Delta')
        ->assertJsonPath('data.0.deleted_at', fn (string $value): bool => $value !== '');
});

it('rejects invalid list filters and create payloads with 422', function (): void {
    blogCategoryApiActor([BlogCategoryPermissions::ViewAny, BlogCategoryPermissions::Create]);

    $this->getJson('/api/blog-categories?status=deleted')->assertStatus(422);
    $this->getJson('/api/blog-categories?sort=id')->assertStatus(422);
    $this->getJson('/api/blog-categories?per_page=101')->assertStatus(422);
    $this->getJson('/api/blog-categories?page=10001')->assertStatus(422);
    $this->postJson('/api/blog-categories', [])->assertStatus(422)->assertJsonValidationErrors('blog_category_name');
    $this->postJson('/api/blog-categories', [
        'blog_category_name' => 'Invalid',
        'status' => 'deleted',
    ])->assertStatus(422)->assertJsonValidationErrors('status');
});

it('blocks suspended accounts even when they hold the permission', function (): void {
    $user = blogCategoryApiActor([BlogCategoryPermissions::ViewAny]);
    $user->update(['status' => UserStatus::Suspended, 'suspended_at' => now()]);

    $this->getJson('/api/blog-categories')->assertForbidden();
});

it('grants fresh-install management to SUPER_ADMIN but not ADMIN', function (): void {
    $this->seed(RolePermissionSeeder::class);
    $superAdmin = User::factory()->create();
    $superAdmin->assignRole('SUPER_ADMIN');
    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');

    Sanctum::actingAs($superAdmin);
    $this->getJson('/api/blog-categories')->assertOk();

    Sanctum::actingAs($admin);
    $this->getJson('/api/blog-categories')->assertForbidden();
});

it('does not register legacy web or old public-feed routes', function (): void {
    $this->getJson('/blog-categories')->assertNotFound();
    $this->getJson('/api/blog-categories/public')->assertNotFound();
});
