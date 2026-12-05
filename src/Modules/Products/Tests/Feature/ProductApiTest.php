<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Products\Models\CategoryProduct;
use Modules\Products\Models\Product;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function productApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function productApiPermissions(): array
{
    return [
        PermissionName::ViewAnyProduct,
        PermissionName::ViewProduct,
        PermissionName::CreateProduct,
        PermissionName::UpdateProduct,
        PermissionName::DeleteProduct,
        PermissionName::RestoreProduct,
        PermissionName::BulkDeleteProduct,
        PermissionName::BulkRestoreProduct,
    ];
}

dataset('product api routes', [
    'index' => ['GET', '/api/products', PermissionName::ViewAnyProduct],
    'store' => ['POST', '/api/products', PermissionName::CreateProduct],
    'bulk delete' => ['POST', '/api/products/bulk-delete', PermissionName::BulkDeleteProduct],
    'bulk restore' => ['POST', '/api/products/bulk-restore', PermissionName::BulkRestoreProduct],
    'show' => ['GET', '/api/products/{uuid}', PermissionName::ViewProduct],
    'update' => ['PUT', '/api/products/{uuid}', PermissionName::UpdateProduct],
    'patch' => ['PATCH', '/api/products/{uuid}', PermissionName::UpdateProduct],
    'destroy' => ['DELETE', '/api/products/{uuid}', PermissionName::DeleteProduct],
    'restore' => ['POST', '/api/products/{uuid}/restore', PermissionName::RestoreProduct],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', Product::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('product api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(productApiUser(array_values(array_filter(
        productApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $product = Product::factory()->create();

    $this->json($method, str_replace('{uuid}', $product->uuid, $uri), ['uuids' => [$product->uuid]])
        ->assertForbidden();
})->with('product api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    Sanctum::actingAs(productApiUser(productApiPermissions()));
    $category = CategoryProduct::factory()->create();

    $uuid = $this->postJson('/api/products', [
        'category_uuid' => $category->uuid,
        'product_name' => 'Qxalpha',
        'price' => 75.26,
    ])
        ->assertCreated()
        ->assertJsonPath('data.product_name', 'Qxalpha')
        ->assertJsonPath('data.price', '75.26')
        ->assertJsonPath('data.category_uuid', $category->uuid)
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    $this->getJson('/api/products?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/products/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/products/{$uuid}", ['price' => null])
        ->assertOk()
        ->assertJsonPath('data.price', null)
        ->assertJsonPath('data.product_name', 'Qxalpha');
    $this->putJson("/api/products/{$uuid}", ['product_name' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.product_name', 'Qxbeta');

    $this->deleteJson("/api/products/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/products/{$uuid}")->assertNotFound();
    $this->getJson('/api/products?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/products/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/products/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/products/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(productApiUser(productApiPermissions()));
    $unknown = '/api/products/0198f000-0000-7000-8000-000000000000';

    $this->postJson('/api/products', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['product_name', 'category_uuid']);
    $this->getJson($unknown)->assertNotFound();
    $this->putJson($unknown, [])->assertNotFound();
    $this->postJson("{$unknown}/restore")->assertNotFound();
});

it('lists the categories for anyone who can view, create or update products', function (PermissionName $permission): void {
    $category = CategoryProduct::factory()->create(['category_product_name' => 'Qxcategory']);
    Sanctum::actingAs(productApiUser([$permission]));

    $this->getJson('/api/products/categories')
        ->assertOk()
        ->assertExactJson([['value' => $category->uuid, 'label' => 'Qxcategory']]);
})->with([
    'view' => PermissionName::ViewAnyProduct,
    'create' => PermissionName::CreateProduct,
    'update' => PermissionName::UpdateProduct,
]);

it('keeps the categories from guests and from unrelated permissions', function (): void {
    $this->getJson('/api/products/categories')->assertUnauthorized();

    Sanctum::actingAs(productApiUser([PermissionName::DeleteProduct]));
    $this->getJson('/api/products/categories')->assertForbidden();
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/products'])->toHaveKeys(['get', 'post'])
        ->and($paths['/products/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/products/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/products/bulk-delete'])->toHaveKey('post')
        ->and($paths['/products/categories'])->toHaveKey('get');
});
