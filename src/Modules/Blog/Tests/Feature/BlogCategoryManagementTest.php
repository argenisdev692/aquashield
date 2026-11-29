<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Modules\Blog\Actions\SaveBlogCategoryAction;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Providers\BlogServiceProvider;
use Modules\Blog\Support\BlogCategoryPermissions;
use Shared\Domain\Ports\StoragePort;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    if (! app()->providerIsLoaded(BlogServiceProvider::class)) {
        app()->register(BlogServiceProvider::class);
    }

    Cache::flush();
    Storage::fake('r2');
});

function blogCategoryManager(): User
{
    $permissions = [
        BlogCategoryPermissions::ViewAny,
        BlogCategoryPermissions::View,
        BlogCategoryPermissions::Create,
        BlogCategoryPermissions::Update,
        BlogCategoryPermissions::Delete,
        BlogCategoryPermissions::Restore,
        BlogCategoryPermissions::BulkDelete,
        BlogCategoryPermissions::BulkRestore,
        BlogCategoryPermissions::Export,
    ];

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);
    Sanctum::actingAs($user);

    return $user;
}

it('creates a category and re-encodes a validated raster upload to WebP through StoragePort', function (): void {
    $manager = blogCategoryManager();

    $response = $this->post('/api/blog-categories', [
        'blog_category_name' => 'Roofing',
        'blog_category_image' => UploadedFile::fake()->image('roofing.png', 120, 120),
    ], ['Accept' => 'application/json'])->assertCreated();

    $category = BlogCategory::query()->whereUuid($response->json('data.uuid'))->sole();
    expect($category->user_id)->toBe($manager->id)
        ->and($category->blog_category_image)->toEndWith('.webp');

    $contents = Storage::disk('r2')->get($category->blog_category_image);
    expect($contents)->toBeString()
        ->and(str_contains($contents, 'WEBP'))->toBeTrue();
    Storage::disk('r2')->assertExists($category->blog_category_image);
});

it('rejects non-raster and undersized image uploads with 422', function (): void {
    blogCategoryManager();

    $this->post('/api/blog-categories', [
        'blog_category_name' => 'Unsafe',
        'blog_category_image' => UploadedFile::fake()->create('payload.php', 20, 'application/x-httpd-php'),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('blog_category_image');

    $this->post('/api/blog-categories', [
        'blog_category_name' => 'Too Small',
        'blog_category_image' => UploadedFile::fake()->image('small.png', 31, 31),
    ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('blog_category_image');
});

it('replaces an image and deletes only the previous database-owned object key', function (): void {
    blogCategoryManager();
    Storage::disk('r2')->put('blog-categories/old.webp', 'old');
    Storage::disk('r2')->put('blog-categories/unrelated.webp', 'keep');
    $category = BlogCategory::factory()->create([
        'blog_category_image' => 'blog-categories/old.webp',
    ]);

    $response = $this->put("/api/blog-categories/{$category->uuid}", [
        'blog_category_image' => UploadedFile::fake()->image('replacement.png', 100, 100),
    ], ['Accept' => 'application/json'])->assertOk();

    $newPath = $response->json('data.blog_category_image');
    expect($newPath)->not->toBe('blog-categories/old.webp');
    Storage::disk('r2')->assertMissing('blog-categories/old.webp');
    Storage::disk('r2')->assertExists($newPath);
    Storage::disk('r2')->assertExists('blog-categories/unrelated.webp');
});

it('never accepts an arbitrary existing object key for image deletion', function (): void {
    blogCategoryManager();
    Storage::disk('r2')->put('blog-categories/victim.webp', 'keep');
    $category = BlogCategory::factory()->create([
        'blog_category_image' => 'blog-categories/victim.webp',
    ]);

    $this->put("/api/blog-categories/{$category->uuid}", [
        'blog_category_name' => 'Attempted Key Deletion',
        'blog_category_image' => 'blog-categories/victim.webp',
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('blog_category_image');

    Storage::disk('r2')->assertExists('blog-categories/victim.webp');
    expect($category->refresh()->blog_category_image)->toBe('blog-categories/victim.webp');
});

it('keeps the existing image on a partial update and separates suspension from deletion', function (): void {
    blogCategoryManager();
    $category = BlogCategory::factory()->create([
        'blog_category_image' => 'blog-categories/existing.webp',
    ]);

    $this->patchJson("/api/blog-categories/{$category->uuid}", [
        'status' => 'suspended',
        'blog_category_description' => null,
    ])->assertOk()
        ->assertJsonPath('data.status', 'suspended')
        ->assertJsonPath('data.deleted_at', null)
        ->assertJsonPath('data.blog_category_image', 'blog-categories/existing.webp');

    $this->assertNotSoftDeleted($category);
});

it('soft-deletes and restores one category while invalidating public reads', function (): void {
    blogCategoryManager();
    Storage::disk('r2')->put('blog-categories/retained.webp', 'retained');
    $category = BlogCategory::factory()->create([
        'blog_category_image' => 'blog-categories/retained.webp',
    ]);
    $this->getJson("/api/public/blog-categories/{$category->uuid}")->assertOk();

    $this->deleteJson("/api/blog-categories/{$category->uuid}")
        ->assertOk()
        ->assertJsonPath('data.deleted_at', fn (string $value): bool => $value !== '');
    $this->assertSoftDeleted($category);
    Storage::disk('r2')->assertExists('blog-categories/retained.webp');
    $this->getJson("/api/public/blog-categories/{$category->uuid}")->assertNotFound();

    $this->postJson("/api/blog-categories/{$category->uuid}/restore")
        ->assertOk()
        ->assertJsonPath('data.deleted_at', null);
    $this->assertNotSoftDeleted($category);
    $this->getJson("/api/public/blog-categories/{$category->uuid}")->assertOk();
});

it('audits single and bulk lifecycle mutations with actor and subject', function (): void {
    $manager = blogCategoryManager();
    $category = BlogCategory::factory()->create();

    $this->deleteJson("/api/blog-categories/{$category->uuid}")->assertOk();
    $this->postJson("/api/blog-categories/{$category->uuid}/restore")->assertOk();

    $bulk = BlogCategory::factory()->count(2)->create();
    $this->postJson('/api/blog-categories/bulk-delete', [
        'uuids' => $bulk->pluck('uuid')->all(),
    ])->assertOk()->assertJsonPath('affected', 2);

    $events = Activity::query()
        ->where('log_name', 'blog.category')
        ->where('causer_id', $manager->id)
        ->where('causer_type', $manager->getMorphClass())
        ->get();

    expect($events->where('event', 'blog.category.deleted')->count())->toBe(3)
        ->and($events->where('event', 'blog.category.restored')->count())->toBe(1)
        ->and($events->firstWhere('subject_id', $category->id)?->subject_type)
        ->toBe($category->getMorphClass());
});

it('reports failed old-image cleanup without failing the committed update', function (): void {
    $manager = blogCategoryManager();
    $category = BlogCategory::factory()->create([
        'blog_category_image' => 'blog-categories/old.webp',
    ]);

    $storage = $this->mock(StoragePort::class);
    $storage->shouldReceive('put')->once()->andReturn('blog-categories/new.webp');
    $storage->shouldReceive('delete')
        ->once()
        ->with('blog-categories/old.webp')
        ->andReturnFalse();

    app(SaveBlogCategoryAction::class)->execute($category, [
        'status' => BlogCategory::STATUS_SUSPENDED,
        'blog_category_image' => UploadedFile::fake()->image('new.png', 100, 100),
    ], $manager->id);

    expect($category->refresh()->status)->toBe(BlogCategory::STATUS_SUSPENDED);
});

it('bulk-deletes and bulk-restores categories with affected counts', function (): void {
    blogCategoryManager();
    $categories = BlogCategory::factory()->count(3)->create();
    $uuids = $categories->pluck('uuid')->all();

    $this->postJson('/api/blog-categories/bulk-delete', ['uuids' => $uuids])
        ->assertOk()
        ->assertJsonPath('affected', 3);

    foreach ($categories as $category) {
        $this->assertSoftDeleted($category);
    }

    $this->postJson('/api/blog-categories/bulk-restore', ['uuids' => $uuids])
        ->assertOk()
        ->assertJsonPath('affected', 3);

    foreach ($categories as $category) {
        $this->assertNotSoftDeleted($category);
    }
});

it('bounds bulk payloads and rejects duplicate UUIDs', function (): void {
    blogCategoryManager();
    $category = BlogCategory::factory()->create();
    $tooMany = array_map(static fn (): string => (string) Str::uuid7(), range(1, 501));

    $this->postJson('/api/blog-categories/bulk-delete', ['uuids' => $tooMany])
        ->assertStatus(422)
        ->assertJsonValidationErrors('uuids');
    $this->postJson('/api/blog-categories/bulk-restore', ['uuids' => [$category->uuid, $category->uuid]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('uuids.1');
});

it('returns a field-level 422 when a name cannot produce a slug', function (): void {
    blogCategoryManager();

    $this->postJson('/api/blog-categories', [
        'blog_category_name' => '!!!',
    ])->assertStatus(422)->assertJsonValidationErrors('blog_category_slug');
});

it('maps duplicate names and slugs to field-level 422 responses', function (): void {
    blogCategoryManager();
    $this->postJson('/api/blog-categories', [
        'blog_category_name' => 'Unique Category',
        'blog_category_slug' => 'unique-category',
    ])->assertCreated();

    $this->postJson('/api/blog-categories', [
        'blog_category_name' => 'Unique Category',
        'blog_category_slug' => 'another-category',
    ])->assertStatus(422)->assertJsonValidationErrors('blog_category_name');

    $this->postJson('/api/blog-categories', [
        'blog_category_name' => 'Another Category',
        'blog_category_slug' => 'unique-category',
    ])->assertStatus(422)->assertJsonValidationErrors('blog_category_slug');
});

it('enforces category name uniqueness at the database layer', function (): void {
    BlogCategory::factory()->create([
        'blog_category_name' => 'Database Unique',
        'blog_category_slug' => 'database-unique',
    ]);

    expect(fn () => BlogCategory::factory()->create([
        'blog_category_name' => 'Database Unique',
        'blog_category_slug' => 'database-unique-other',
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('rejects an update loaded before a concurrent soft delete', function (): void {
    $manager = blogCategoryManager();
    $category = BlogCategory::factory()->create();
    $stale = $category->fresh();
    $category->delete();

    expect(fn () => app(SaveBlogCategoryAction::class)->execute(
        $stale,
        ['status' => BlogCategory::STATUS_ACTIVE],
        $manager->id,
    ))->toThrow(ModelNotFoundException::class);
});

it('maps a database slug uniqueness race to a slug validation error', function (): void {
    $manager = blogCategoryManager();
    BlogCategory::factory()->create(['blog_category_slug' => 'race-slug']);

    try {
        app(SaveBlogCategoryAction::class)->execute(null, [
            'blog_category_name' => 'Race',
            'blog_category_slug' => 'race-slug',
        ], $manager->id);
        $this->fail('The duplicate slug should have failed.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('blog_category_slug');
    }
});

it('returns 404 when deleting, restoring or updating the wrong lifecycle state', function (): void {
    blogCategoryManager();
    $live = BlogCategory::factory()->create();
    $deleted = BlogCategory::factory()->create();
    $deleted->delete();

    $this->postJson("/api/blog-categories/{$live->uuid}/restore")->assertNotFound();
    $this->deleteJson('/api/blog-categories/'.Str::uuid7())->assertNotFound();
    $this->patchJson("/api/blog-categories/{$deleted->uuid}", ['status' => 'active'])->assertNotFound();
});
