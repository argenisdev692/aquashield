<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Products\Models\CategoryProduct;
use Modules\Products\Models\Product;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function categoryRuleActor(): User
{
    $user = User::factory()->create();

    foreach ([
        PermissionName::DeleteCategoryProduct,
        PermissionName::BulkDeleteCategoryProduct,
        PermissionName::RestoreCategoryProduct,
        PermissionName::RestoreProduct,
        PermissionName::BulkRestoreProduct,
    ] as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @param string $base '' for the web, '/api' for Sanctum */
function categoryRuleSignIn(string $base): void
{
    test()->actingAs(categoryRuleActor(), $base === '' ? 'web' : 'sanctum');
}

dataset('category rule transports', ['web' => '', 'api' => '/api']);

it('refuses to delete a category with an active product and names it', function (string $base): void {
    categoryRuleSignIn($base);
    $category = CategoryProduct::factory()->create(['category_product_name' => 'Qxequipment']);
    Product::factory()->count(2)->create(['product_category_id' => $category->id]);

    $this->deleteJson("{$base}/category-products/{$category->uuid}")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['uuids' => 'Qxequipment (2)']);

    $this->assertNotSoftDeleted($category);
})->with('category rule transports');

it('refuses a whole bulk delete when one category is in use', function (string $base): void {
    categoryRuleSignIn($base);
    $used = CategoryProduct::factory()->create();
    $empty = CategoryProduct::factory()->create();
    Product::factory()->create(['product_category_id' => $used->id]);

    $this->postJson("{$base}/category-products/bulk-delete", ['uuids' => [$used->uuid, $empty->uuid]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');

    $this->assertNotSoftDeleted($used);
    $this->assertNotSoftDeleted($empty);
})->with('category rule transports');

it('deletes a category whose products are all deleted and audits it', function (): void {
    categoryRuleSignIn('');
    $category = CategoryProduct::factory()->create();
    Product::factory()->create(['product_category_id' => $category->id])->delete();

    $this->delete("/category-products/{$category->uuid}")->assertRedirect()->assertSessionHasNoErrors();

    $this->assertSoftDeleted($category);
    expect(Activity::query()
        ->where('subject_type', $category->getMorphClass())
        ->where('subject_id', $category->id)
        ->where('event', 'deleted')
        ->exists())->toBeTrue();
});

it('keeps a product deleted until its category is restored', function (string $base): void {
    categoryRuleSignIn($base);
    $category = CategoryProduct::factory()->create();
    $product = Product::factory()->create(['product_category_id' => $category->id]);
    $product->delete();
    $category->delete();
    $verb = $base === '' ? 'patchJson' : 'postJson';

    $this->{$verb}("{$base}/products/{$product->uuid}/restore")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');
    $this->assertSoftDeleted($product);

    $this->{$verb}("{$base}/category-products/{$category->uuid}/restore");
    $this->assertNotSoftDeleted($category);
    $this->{$verb}("{$base}/products/{$product->uuid}/restore");
    $this->assertNotSoftDeleted($product);
})->with('category rule transports');

it('refuses a whole bulk restore when one category is deleted', function (string $base): void {
    categoryRuleSignIn($base);
    $gone = CategoryProduct::factory()->create();
    $orphan = Product::factory()->create(['product_category_id' => $gone->id]);
    $other = Product::factory()->create();
    $orphan->delete();
    $other->delete();
    $gone->delete();

    $this->postJson("{$base}/products/bulk-restore", ['uuids' => [$orphan->uuid, $other->uuid]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('uuids');

    $this->assertSoftDeleted($orphan);
    $this->assertSoftDeleted($other);
})->with('category rule transports');
