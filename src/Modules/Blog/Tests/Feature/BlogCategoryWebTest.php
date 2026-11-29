<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Providers\BlogServiceProvider;
use Modules\Blog\Support\BlogCategoryPermissions;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostEloquentModel;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    if (! app()->providerIsLoaded(BlogServiceProvider::class)) {
        app()->register(BlogServiceProvider::class);
    }

    Cache::flush();
    Storage::fake('r2');
});

/** @param list<string> $permissions */
function blogCategoryWebActor(array $permissions = []): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    return $user;
}

function blogCategoryWebExportBody(Response $response): string
{
    ob_start();

    try {
        $response->sendContent();
        $body = (string) ob_get_contents();
    } finally {
        ob_end_clean();
    }

    return $body;
}

it('redirects guests to login', function (): void {
    $this->get('/blog-categories')->assertRedirect('/login');
});

it('forbids authenticated users without the singular view permission', function (): void {
    $actor = blogCategoryWebActor();
    $category = BlogCategory::factory()->create();

    $this->actingAs($actor)->get('/blog-categories')->assertForbidden();
    $this->actingAs($actor)->get("/blog-categories/{$category->uuid}")->assertForbidden();
    $this->actingAs($actor)->get('/blog-categories/create')->assertForbidden();
    $this->actingAs($actor)->post('/blog-categories', [])->assertForbidden();
});

it('renders the index with shared table filters and capabilities', function (): void {
    $actor = blogCategoryWebActor([
        BlogCategoryPermissions::ViewAny,
        BlogCategoryPermissions::View,
        BlogCategoryPermissions::Create,
        BlogCategoryPermissions::Update,
        BlogCategoryPermissions::Delete,
        BlogCategoryPermissions::Restore,
        BlogCategoryPermissions::BulkDelete,
        BlogCategoryPermissions::BulkRestore,
        BlogCategoryPermissions::Export,
    ]);
    BlogCategory::factory()->create(['blog_category_name' => 'Alpha', 'status' => 'active']);
    $category = BlogCategory::factory()->create([
        'blog_category_name' => 'Beta',
        'status' => 'suspended',
    ]);

    $this->actingAs($actor)
        ->get('/blog-categories?search=Beta&filter[status]=suspended&sort=blog_category_name&per_page=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('BlogCategories/Index')
            ->has('categories.data', 1)
            ->where('categories.data.0.uuid', $category->uuid)
            /*
             * The client parses this with `new Date(...)`. A zone-less
             * "Y-m-d H:i:s" would be read as local time and displayed
             * shifted; the offset is the contract, not decoration.
             */
            ->where('categories.data.0.created_at', fn (?string $value): bool => is_string($value)
                && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', $value) === 1)
            ->where('categories.total', 1)
            ->where('filters.status', 'suspended')
            ->where('filters.sort', 'blog_category_name')
            ->where('canCreate', true)
            ->where('canView', true)
            ->where('canUpdate', true)
            ->where('canDelete', true)
            ->where('canRestore', true)
            ->where('canBulkDelete', true)
            ->where('canBulkRestore', true)
            ->where('canExport', true)
        );
});

it('counts the posts filed under each category', function (): void {
    $actor = blogCategoryWebActor([
        BlogCategoryPermissions::ViewAny,
        BlogCategoryPermissions::View,
    ]);
    $used = BlogCategory::factory()->create(['blog_category_name' => 'Used']);
    BlogCategory::factory()->create(['blog_category_name' => 'Unused']);

    PostEloquentModel::factory()->count(2)->create(['category_id' => $used->id]);

    $this->actingAs($actor)
        ->get('/blog-categories?sort=blog_category_name')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('categories.data.0.blog_category_name', 'Unused')
            ->where('categories.data.0.posts_count', 0)
            ->where('categories.data.1.blog_category_name', 'Used')
            ->where('categories.data.1.posts_count', 2)
        );

    $this->actingAs($actor)
        ->get("/blog-categories/{$used->uuid}")
        ->assertInertia(fn (Assert $page) => $page->where('category.data.posts_count', 2));
});

it('renders the create screen and stores a category with a re-encoded image', function (): void {
    $actor = blogCategoryWebActor([
        BlogCategoryPermissions::Create,
        BlogCategoryPermissions::View,
    ]);

    $this->actingAs($actor)
        ->get('/blog-categories/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('BlogCategories/Create'));

    $response = $this->actingAs($actor)
        ->from('/blog-categories/create')
        ->post('/blog-categories', [
            'blog_category_name' => 'Water Mitigation',
            'blog_category_description' => 'Drying and restoration',
            'blog_category_status' => 'ignored',
            'status' => 'active',
            'blog_category_image' => UploadedFile::fake()->image('water.png', 120, 120),
        ]);

    $category = BlogCategory::query()->sole();
    $response->assertRedirect(route('blog-categories.show', ['uuid' => $category->uuid]));
    expect($category->blog_category_slug)->toBe('water-mitigation')
        ->and($category->user_id)->toBe($actor->id)
        ->and($category->blog_category_image)->toEndWith('.webp');
    Storage::disk('r2')->assertExists($category->blog_category_image);
});

it('renders the edit screen and updates a category', function (): void {
    $actor = blogCategoryWebActor([
        BlogCategoryPermissions::Update,
        BlogCategoryPermissions::View,
    ]);
    $category = BlogCategory::factory()->create(['blog_category_name' => 'Before']);

    $this->actingAs($actor)
        ->get("/blog-categories/{$category->uuid}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('BlogCategories/Edit')
            ->where('category.data.uuid', $category->uuid)
        );

    $this->actingAs($actor)
        ->put("/blog-categories/{$category->uuid}", [
            'blog_category_name' => 'After',
            'status' => 'suspended',
        ])
        ->assertRedirect(route('blog-categories.show', ['uuid' => $category->uuid]));

    expect($category->refresh()->blog_category_name)->toBe('After')
        ->and($category->status)->toBe('suspended');
});

it('returns field-level validation errors from the web write boundary', function (): void {
    $actor = blogCategoryWebActor([
        BlogCategoryPermissions::Create,
        BlogCategoryPermissions::ViewAny,
    ]);

    $this->actingAs($actor)
        ->from('/blog-categories/create')
        ->post('/blog-categories', [])
        ->assertSessionHasErrors('blog_category_name');

    $this->actingAs($actor)
        ->getJson('/blog-categories?filter[status]=deleted')
        ->assertStatus(422)
        ->assertJsonValidationErrors('status');
});

it('shows, soft-deletes and restores a category through Inertia routes', function (): void {
    $actor = blogCategoryWebActor([
        BlogCategoryPermissions::View,
        BlogCategoryPermissions::Delete,
        BlogCategoryPermissions::Restore,
    ]);
    $category = BlogCategory::factory()->create();

    $this->actingAs($actor)
        ->get("/blog-categories/{$category->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('BlogCategories/Show')
            ->where('category.data.uuid', $category->uuid)
            ->where('canDelete', true)
            ->where('canRestore', false)
        );

    $this->actingAs($actor)
        ->from("/blog-categories/{$category->uuid}")
        ->delete("/blog-categories/{$category->uuid}")
        ->assertRedirect("/blog-categories/{$category->uuid}")
        ->assertSessionHas('status');
    $this->assertSoftDeleted($category);

    $this->actingAs($actor)
        ->get("/blog-categories/{$category->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('category.data.deleted_at', fn (string $value): bool => $value !== '')
            ->where('canDelete', false)
            ->where('canRestore', true)
        );

    /*
     * A single-row restore is reachable from the list row menu and must land
     * back on that list (filter, page and scroll intact), exactly like delete
     * and bulk restore. The detail page is the referrer when restored there.
     */
    $this->actingAs($actor)
        ->from('/blog-categories?filter[trashed]=1')
        ->patch("/blog-categories/{$category->uuid}/restore")
        ->assertRedirect('/blog-categories?filter[trashed]=1');
    $this->assertNotSoftDeleted($category);
});

it('bulk-deletes and bulk-restores the selected categories', function (): void {
    $actor = blogCategoryWebActor([
        BlogCategoryPermissions::BulkDelete,
        BlogCategoryPermissions::BulkRestore,
    ]);
    $categories = BlogCategory::factory()->count(3)->create();
    $uuids = $categories->pluck('uuid')->all();

    $this->actingAs($actor)
        ->from('/blog-categories')
        ->post('/blog-categories/bulk-delete', ['uuids' => $uuids])
        ->assertRedirect('/blog-categories')
        ->assertSessionHas('status', '3 categories deleted.');

    foreach ($categories as $category) {
        $this->assertSoftDeleted($category);
    }

    $this->actingAs($actor)
        ->from('/blog-categories?filter[trashed]=1')
        ->post('/blog-categories/bulk-restore', ['uuids' => $uuids])
        ->assertRedirect('/blog-categories?filter[trashed]=1')
        ->assertSessionHas('status', '3 categories restored.');

    foreach ($categories as $category) {
        $this->assertNotSoftDeleted($category);
    }
});

it('exports the same filtered rows as the index and requires list access', function (): void {
    $actor = blogCategoryWebActor([
        BlogCategoryPermissions::ViewAny,
        BlogCategoryPermissions::Export,
    ]);
    BlogCategory::factory()->create(['blog_category_name' => 'Kept', 'status' => 'active']);
    BlogCategory::factory()->create(['blog_category_name' => 'Dropped', 'status' => 'suspended']);

    $response = $this->actingAs($actor)
        ->get('/blog-categories/export/csv?filter[status]=active&sort=blog_category_name')
        ->assertOk();
    $body = blogCategoryWebExportBody($response->baseResponse);

    expect($body)->toContain('Kept')->not->toContain('Dropped');

    $viewOnly = blogCategoryWebActor([BlogCategoryPermissions::ViewAny]);
    $this->actingAs($viewOnly)
        ->get('/blog-categories/export/csv')
        ->assertForbidden();

    $exportOnly = blogCategoryWebActor([BlogCategoryPermissions::Export]);
    $this->actingAs($exportOnly)
        ->get('/blog-categories/export/csv')
        ->assertForbidden();
});

it('returns 404 for malformed and unknown UUIDs', function (): void {
    $actor = blogCategoryWebActor([BlogCategoryPermissions::View]);

    $this->actingAs($actor)->get('/blog-categories/not-a-uuid')->assertNotFound();
    $this->actingAs($actor)->get('/blog-categories/018f0f4e-7b6a-7cc2-8a4e-9d0f6f52d111')->assertNotFound();
});
