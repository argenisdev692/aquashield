<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Providers\BlogServiceProvider;
use Modules\Blog\Support\BlogCategoryPermissions;
use Modules\Users\Enums\UserStatus;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    if (! app()->providerIsLoaded(BlogServiceProvider::class)) {
        app()->register(BlogServiceProvider::class);
    }

    Cache::flush();
});

/** @return list<string> */
function blogCategoryAllPermissions(): array
{
    return [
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
}

/** @param list<string> $permissions */
function blogCategoryAuthorizationActor(array $permissions = []): User
{
    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $user = User::factory()->create();

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    return $user;
}

it('rejects guests on every API management endpoint', function (string $method, string $uri, array $payload): void {
    $category = BlogCategory::factory()->create();
    $uri = str_replace('{uuid}', $category->uuid, $uri);

    $this->json($method, $uri, $payload)->assertUnauthorized();
})->with([
    ['GET', '/api/blog-categories', []],
    ['POST', '/api/blog-categories', []],
    ['GET', '/api/blog-categories/{uuid}', []],
    ['PATCH', '/api/blog-categories/{uuid}', []],
    ['DELETE', '/api/blog-categories/{uuid}', []],
    ['POST', '/api/blog-categories/{uuid}/restore', []],
    ['POST', '/api/blog-categories/bulk-delete', ['uuids' => []]],
    ['POST', '/api/blog-categories/bulk-restore', ['uuids' => []]],
    ['GET', '/api/blog-categories/export/csv', []],
]);

it('forbids authenticated users without the route permission on every API management endpoint', function (
    string $method,
    string $uri,
    array $payload,
): void {
    Sanctum::actingAs(blogCategoryAuthorizationActor());
    $category = BlogCategory::factory()->create();
    $uri = str_replace('{uuid}', $category->uuid, $uri);
    $payload = array_replace_recursive($payload, ['uuids' => [$category->uuid]]);

    $this->json($method, $uri, $payload)->assertForbidden();
})->with([
    ['GET', '/api/blog-categories', []],
    ['POST', '/api/blog-categories', []],
    ['GET', '/api/blog-categories/{uuid}', []],
    ['PATCH', '/api/blog-categories/{uuid}', []],
    ['DELETE', '/api/blog-categories/{uuid}', []],
    ['POST', '/api/blog-categories/{uuid}/restore', []],
    ['POST', '/api/blog-categories/bulk-delete', ['uuids' => []]],
    ['POST', '/api/blog-categories/bulk-restore', ['uuids' => []]],
    ['GET', '/api/blog-categories/export/csv', []],
]);

it('does not substitute a sibling permission for the required API mutation permission', function (
    string $method,
    string $uri,
    string $requiredPermission,
    array $payload,
): void {
    $permissions = array_values(array_diff(
        blogCategoryAllPermissions(),
        [$requiredPermission],
    ));
    Sanctum::actingAs(blogCategoryAuthorizationActor($permissions));
    $category = BlogCategory::factory()->create();
    $uri = str_replace('{uuid}', $category->uuid, $uri);

    $this->json($method, $uri, $payload)->assertForbidden();
})->with([
    ['POST', '/api/blog-categories', BlogCategoryPermissions::Create, []],
    ['PATCH', '/api/blog-categories/{uuid}', BlogCategoryPermissions::Update, []],
    ['DELETE', '/api/blog-categories/{uuid}', BlogCategoryPermissions::Delete, []],
    ['POST', '/api/blog-categories/{uuid}/restore', BlogCategoryPermissions::Restore, []],
    ['POST', '/api/blog-categories/bulk-delete', BlogCategoryPermissions::BulkDelete, ['uuids' => []]],
    ['POST', '/api/blog-categories/bulk-restore', BlogCategoryPermissions::BulkRestore, ['uuids' => []]],
]);

it('validates API mutation payloads before writing', function (): void {
    Sanctum::actingAs(blogCategoryAuthorizationActor(blogCategoryAllPermissions()));
    $category = BlogCategory::factory()->create();

    $this->patchJson("/api/blog-categories/{$category->uuid}", ['status' => 'deleted'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('status');
    $this->postJson('/api/blog-categories/bulk-delete', ['uuids' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');
    $this->postJson('/api/blog-categories/bulk-restore', ['uuids' => [$category->uuid, $category->uuid]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids.1');
});

it('throttles repeated category exports', function (): void {
    Sanctum::actingAs(blogCategoryAuthorizationActor(blogCategoryAllPermissions()));
    $statuses = [];

    for ($request = 1; $request <= 11; $request++) {
        $statuses[] = $this->getJson('/api/blog-categories/export/csv')->baseResponse->getStatusCode();
    }

    expect($statuses)->toContain(429)
        ->and(max($statuses))->toBeLessThan(500);
});

it('redirects guests on every web management endpoint', function (string $method, string $uri): void {
    $category = BlogCategory::factory()->create();
    $uri = str_replace('{uuid}', $category->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
})->with([
    ['GET', '/blog-categories'],
    ['GET', '/blog-categories/create'],
    ['POST', '/blog-categories'],
    ['GET', '/blog-categories/{uuid}'],
    ['GET', '/blog-categories/{uuid}/edit'],
    ['PUT', '/blog-categories/{uuid}'],
    ['DELETE', '/blog-categories/{uuid}'],
    ['PATCH', '/blog-categories/{uuid}/restore'],
    ['POST', '/blog-categories/bulk-delete'],
    ['POST', '/blog-categories/bulk-restore'],
    ['GET', '/blog-categories/export/csv'],
]);

it('forbids authenticated users without the route permission on every web management endpoint', function (
    string $method,
    string $uri,
): void {
    $this->actingAs(blogCategoryAuthorizationActor());
    $category = BlogCategory::factory()->create();
    $uri = str_replace('{uuid}', $category->uuid, $uri);

    $this->call($method, $uri)->assertForbidden();
})->with([
    ['GET', '/blog-categories'],
    ['GET', '/blog-categories/create'],
    ['POST', '/blog-categories'],
    ['GET', '/blog-categories/{uuid}'],
    ['GET', '/blog-categories/{uuid}/edit'],
    ['PUT', '/blog-categories/{uuid}'],
    ['DELETE', '/blog-categories/{uuid}'],
    ['PATCH', '/blog-categories/{uuid}/restore'],
    ['POST', '/blog-categories/bulk-delete'],
    ['POST', '/blog-categories/bulk-restore'],
    ['GET', '/blog-categories/export/csv'],
]);

it('validates web mutation payloads and blocks suspended accounts', function (): void {
    $actor = blogCategoryAuthorizationActor(blogCategoryAllPermissions());
    $category = BlogCategory::factory()->create();

    $this->actingAs($actor)
        ->put("/blog-categories/{$category->uuid}", ['status' => 'deleted'])
        ->assertSessionHasErrors('status');
    $this->actingAs($actor)
        ->post('/blog-categories/bulk-delete', ['uuids' => []])
        ->assertSessionHasErrors('uuids');

    $actor->update(['status' => UserStatus::Suspended, 'suspended_at' => now()]);
    $this->actingAs($actor)
        ->get('/blog-categories')
        ->assertRedirect('/login')
        ->assertSessionHasErrors('email');
});
