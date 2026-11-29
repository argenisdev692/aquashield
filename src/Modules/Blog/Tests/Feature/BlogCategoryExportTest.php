<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Blog\Data\BlogCategoryFilterData;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Providers\BlogServiceProvider;
use Modules\Blog\Queries\BlogCategoryQuery;
use Modules\Blog\Support\BlogCategoryPermissions;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    if (! app()->providerIsLoaded(BlogServiceProvider::class)) {
        app()->register(BlogServiceProvider::class);
    }
});

function blogCategoryExporter(
    array $permissions = [BlogCategoryPermissions::ViewAny, BlogCategoryPermissions::Export],
): User {
    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $user = User::factory()->create();

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    Sanctum::actingAs($user);

    return $user;
}

function blogCategoryStreamedBody(Response $response): string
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

it('requires authentication and the singular export permission', function (): void {
    $this->getJson('/api/blog-categories/export/csv')->assertUnauthorized();

    blogCategoryExporter([BlogCategoryPermissions::ViewAny]);
    $this->getJson('/api/blog-categories/export/csv')->assertForbidden();

    blogCategoryExporter([BlogCategoryPermissions::Export]);
    $this->getJson('/api/blog-categories/export/csv')->assertForbidden();

    blogCategoryExporter(['EXPORT_BLOG_CATEGORIES']);
    $this->getJson('/api/blog-categories/export/csv')->assertForbidden();
});

it('counts the same filtered rows that the export streams', function (): void {
    BlogCategory::factory()->create(['status' => 'active']);
    BlogCategory::factory()->create(['status' => 'suspended']);
    $deleted = BlogCategory::factory()->create(['status' => 'active']);
    $deleted->delete();

    $filters = BlogCategoryFilterData::forTableQuery(['status' => 'active']);

    expect(app(BlogCategoryQuery::class)->count($filters))->toBe(1);
});

it('streams CSV with UUIDs and canonical snake_case columns but no numeric ids', function (): void {
    BlogCategory::factory()->create(['blog_category_name' => 'Exportable']);
    blogCategoryExporter();

    $response = $this->getJson('/api/blog-categories/export/csv')->assertOk();
    $body = blogCategoryStreamedBody($response->baseResponse);

    expect($body)->toContain('uuid', 'blog_category_name', 'blog_category_slug', 'status', 'Exportable')
        ->and($body)->not->toContain('user_id');
});

it('streams XLSX with the spreadsheet content type', function (): void {
    BlogCategory::factory()->create();
    blogCategoryExporter();

    $this->getJson('/api/blog-categories/export/xlsx')
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it('applies the same search, status, trashed and sort filters as the admin list', function (): void {
    BlogCategory::factory()->create(['blog_category_name' => 'Kept', 'status' => 'active']);
    BlogCategory::factory()->create(['blog_category_name' => 'Dropped', 'status' => 'active']);
    BlogCategory::factory()->create(['blog_category_name' => 'Suspended', 'status' => 'suspended']);
    $deleted = BlogCategory::factory()->create(['blog_category_name' => 'Deleted', 'status' => 'active']);
    $deleted->delete();
    blogCategoryExporter();

    $filtered = blogCategoryStreamedBody(
        $this->getJson('/api/blog-categories/export/csv?search=Kept&status=active&sort=blog_category_name')
            ->assertOk()->baseResponse,
    );
    expect($filtered)->toContain('Kept')->not->toContain('Dropped', 'Suspended', 'Deleted');

    $trashed = blogCategoryStreamedBody(
        $this->getJson('/api/blog-categories/export/csv?trashed=1&status=active')
            ->assertOk()->baseResponse,
    );
    expect($trashed)->toContain('Deleted')->not->toContain('Kept', 'Dropped', 'Suspended');
});

it('rejects unsupported formats without advertising PDF and validates shared filters', function (): void {
    blogCategoryExporter();

    $this->getJson('/api/blog-categories/export/pdf')->assertNotFound();
    $this->getJson('/api/blog-categories/export/exe')->assertNotFound();
    $this->getJson('/api/blog-categories/export/csv?sort=id')
        ->assertStatus(422)
        ->assertJsonValidationErrors('sort');
});

it('neutralises spreadsheet formulas in exported cells', function (): void {
    BlogCategory::factory()->create([
        'blog_category_name' => '=HYPERLINK("http://evil.test","click")',
    ]);
    blogCategoryExporter();

    $body = blogCategoryStreamedBody(
        $this->getJson('/api/blog-categories/export/csv')->assertOk()->baseResponse,
    );

    expect($body)->toContain("'=HYPERLINK")
        ->and($body)->not->toContain("\n=HYPERLINK");
});
