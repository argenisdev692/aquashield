<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Products\Models\CategoryProduct;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function categoryProductApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function categoryProductApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_CATEGORY_PRODUCT'),
    ));
}

dataset('categoryProduct api routes', [
    'index' => ['GET', '/api/category-products', PermissionName::ViewAnyCategoryProduct],
    'store' => ['POST', '/api/category-products', PermissionName::CreateCategoryProduct],
    'bulk delete' => ['POST', '/api/category-products/bulk-delete', PermissionName::BulkDeleteCategoryProduct],
    'bulk restore' => ['POST', '/api/category-products/bulk-restore', PermissionName::BulkRestoreCategoryProduct],
    'show' => ['GET', '/api/category-products/{uuid}', PermissionName::ViewCategoryProduct],
    'update' => ['PUT', '/api/category-products/{uuid}', PermissionName::UpdateCategoryProduct],
    'patch' => ['PATCH', '/api/category-products/{uuid}', PermissionName::UpdateCategoryProduct],
    'destroy' => ['DELETE', '/api/category-products/{uuid}', PermissionName::DeleteCategoryProduct],
    'restore' => ['POST', '/api/category-products/{uuid}/restore', PermissionName::RestoreCategoryProduct],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', CategoryProduct::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('categoryProduct api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(categoryProductApiUser(array_values(array_filter(
        categoryProductApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = CategoryProduct::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('categoryProduct api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = categoryProductApiUser(categoryProductApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/category-products', ['category_product_name' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.category_product_name', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    $this->getJson('/api/category-products?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/category-products/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/category-products/{$uuid}", ['category_product_name' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.category_product_name', 'Qxbeta');

    $this->deleteJson("/api/category-products/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/category-products/{$uuid}")->assertNotFound();
    $this->getJson('/api/category-products?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/category-products/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/category-products/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/category-products/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(categoryProductApiUser(categoryProductApiPermissions()));
    CategoryProduct::factory()->create(['category_product_name' => 'Qxalpha']);

    $this->postJson('/api/category-products', [])->assertUnprocessable()->assertJsonValidationErrors('category_product_name');
    $this->postJson('/api/category-products', ['category_product_name' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category_product_name');
    $this->getJson('/api/category-products/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/category-products/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/category-products/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = CategoryProduct::factory()->create(['category_product_name' => 'Qxalpha']);
    $record->delete();
    $other = CategoryProduct::factory()->create(['category_product_name' => 'Qxbeta']);
    $this->actingAs(categoryProductApiUser([PermissionName::UpdateCategoryProduct]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/category-products/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/category-products/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/category-products/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/category-products/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(categoryProductApiUser([PermissionName::ViewAnyCategoryProduct]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('rejects a phone probe on a catalogue without phones', function (): void {
    Sanctum::actingAs(categoryProductApiUser([PermissionName::CreateCategoryProduct]));

    $this->getJson('/api/category-products/availability?field=phone&value=8887354611')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/category-products'])->toHaveKeys(['get', 'post'])
        ->and($paths['/category-products/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/category-products/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/category-products/availability'])->toHaveKey('get');
});
