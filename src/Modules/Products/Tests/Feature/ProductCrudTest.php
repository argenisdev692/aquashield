<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\CategoryProductSeeder;
use Database\Seeders\ProductSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Products\Data\ProductData;
use Modules\Products\Models\CategoryProduct;
use Modules\Products\Models\Product;
use Modules\Products\Support\ProductValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function productPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => preg_match(
            '/^(VIEW_ANY|VIEW|CREATE|UPDATE|DELETE|RESTORE|BULK_DELETE|BULK_RESTORE)_PRODUCT$/',
            $permission->value,
        ) === 1,
    ));
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function productActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? productPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function productNames(string $query = ''): array
{
    $names = [];

    test()->get('/products'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('Products/Index', false);
            $names = array_column($page->toArray()['props']['products']['data'], 'product_name');
        });

    return $names;
}

dataset('product routes', [
    'index' => ['GET', '/products', PermissionName::ViewAnyProduct],
    'create' => ['GET', '/products/create', PermissionName::CreateProduct],
    'store' => ['POST', '/products', PermissionName::CreateProduct],
    'bulk delete' => ['POST', '/products/bulk-delete', PermissionName::BulkDeleteProduct],
    'bulk restore' => ['POST', '/products/bulk-restore', PermissionName::BulkRestoreProduct],
    'show' => ['GET', '/products/{uuid}', PermissionName::ViewProduct],
    'edit' => ['GET', '/products/{uuid}/edit', PermissionName::UpdateProduct],
    'update' => ['PUT', '/products/{uuid}', PermissionName::UpdateProduct],
    'destroy' => ['DELETE', '/products/{uuid}', PermissionName::DeleteProduct],
    'restore' => ['PATCH', '/products/{uuid}/restore', PermissionName::RestoreProduct],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', Product::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('product routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        productPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $product = Product::factory()->create();

    $this->actingAs(productActor($others))
        ->json($method, str_replace('{uuid}', $product->uuid, $uri), ['uuids' => [$product->uuid]])
        ->assertForbidden();

    expect(Product::query()->count())->toBe(1);
})->with('product routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(productActor());
    $unknown = '/products/0198f000-0000-7000-8000-000000000000';

    $this->get('/products/1')->assertNotFound();
    $this->get($unknown)->assertNotFound();
    $this->get("{$unknown}/edit")->assertNotFound();
    $this->put($unknown, [])->assertNotFound();
    $this->delete($unknown)->assertNotFound();
    $this->patch("{$unknown}/restore")->assertNotFound();
});

it('creates a product with a canonical name and ignores server-owned fields', function (): void {
    $category = CategoryProduct::factory()->create();
    $other = CategoryProduct::factory()->create();

    $response = $this->actingAs(productActor())->post('/products', [
        'category_uuid' => $category->uuid,
        'product_name' => '  Qxair    Mover ',
        'price' => '55.5',
        'unit' => 'EA',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'product_category_id' => $other->id,
    ]);

    $product = Product::query()->sole();
    $response->assertRedirect("/products/{$product->uuid}");

    expect($product->product_name)->toBe('Qxair Mover')
        ->and($product->price)->toBe('55.50')
        ->and($product->product_category_id)->toBe($category->id)
        ->and($product->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000');
});

it('exposes the product without any numeric id and with its category', function (): void {
    $category = CategoryProduct::factory()->create(['category_product_name' => 'Qxequipment']);
    $product = Product::factory()->for($category, 'category')->create(['price' => '8500']);

    $this->actingAs(productActor())
        ->get("/products/{$product->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Show', false)
            ->where('product.data.price', '8500.00')
            ->where('product.data.category_uuid', $category->uuid)
            ->where('product.data.category_name', 'Qxequipment')
            ->missing('product.data.id')
            ->missing('product.data.product_category_id'));
});

it('offers the active categories to the form', function (): void {
    CategoryProduct::factory()->create(['category_product_name' => 'Qxbeta']);
    CategoryProduct::factory()->create(['category_product_name' => 'Qxalpha']);
    CategoryProduct::factory()->create(['category_product_name' => 'Qxgone'])->delete();

    $this->actingAs(productActor())
        ->get('/products/create')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Products/Create', false)
            ->has('categories', 2)
            ->where('categories.0.label', 'Qxalpha')
            ->where('categories.1.label', 'Qxbeta'));
});

it('rejects invalid input', function (array $payload, string $field): void {
    $valid = [
        'category_uuid' => CategoryProduct::factory()->create()->uuid,
        'product_name' => 'Qxvalid',
    ];

    $this->actingAs(productActor())
        ->postJson('/products', [...$valid, ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Product::query()->count())->toBe(0);
})->with([
    'no name' => [['product_name' => ''], 'product_name'],
    'name too long' => [['product_name' => str_repeat('a', 256)], 'product_name'],
    'no category' => [['category_uuid' => null], 'category_uuid'],
    'category not a uuid' => [['category_uuid' => '1'], 'category_uuid'],
    'unknown category' => [['category_uuid' => '0198f000-0000-7000-8000-000000000000'], 'category_uuid'],
    'negative price' => [['price' => '-1'], 'price'],
    'three decimals' => [['price' => '1.005'], 'price'],
    'price over the column' => [['price' => '100000000'], 'price'],
    'price not a number' => [['price' => 'free'], 'price'],
    'unit too long' => [['unit' => str_repeat('a', 51)], 'unit'],
]);

it('refuses a deleted category on create and on update', function (): void {
    $deleted = CategoryProduct::factory()->create();
    $deleted->delete();
    $product = Product::factory()->create();
    $this->actingAs(productActor());

    $this->postJson('/products', ['category_uuid' => $deleted->uuid, 'product_name' => 'Qxnew'])
        ->assertJsonValidationErrors('category_uuid');
    $this->putJson("/products/{$product->uuid}", ['category_uuid' => $deleted->uuid])
        ->assertJsonValidationErrors('category_uuid');

    expect(Product::query()->sole()->product_category_id)->toBe($product->product_category_id);
});

it('updates only what was sent and keeps a product editable after its category was deleted', function (): void {
    $product = Product::factory()->create(['product_name' => 'Qxold', 'unit' => 'SF', 'price' => '1.00']);
    $product->category->delete();

    $this->actingAs(productActor())
        ->put("/products/{$product->uuid}", ['price' => '2.25'])
        ->assertRedirect("/products/{$product->uuid}");

    $product->refresh();

    expect($product->price)->toBe('2.25')
        ->and($product->product_name)->toBe('Qxold')
        ->and($product->unit)->toBe('SF');

    $this->get("/products/{$product->uuid}")
        ->assertInertia(fn (Assert $page) => $page->has('product.data.category_name'));
});

it('audits creation, a change, deletion and restoration', function (): void {
    $actor = productActor();
    $first = CategoryProduct::factory()->create();
    $second = CategoryProduct::factory()->create();
    $this->actingAs($actor);

    $this->post('/products', ['category_uuid' => $first->uuid, 'product_name' => 'Qxaudit', 'price' => '10']);
    $product = Product::query()->sole();
    $this->put("/products/{$product->uuid}", ['category_uuid' => $second->uuid, 'price' => '12']);
    $this->put("/products/{$product->uuid}", ['price' => '12.00']);
    $this->delete("/products/{$product->uuid}");
    $this->patch("/products/{$product->uuid}/restore");

    $entries = Activity::query()->where('log_name', 'product')->orderBy('id')->get();
    $update = $entries->firstWhere('event', 'updated');

    expect($entries->pluck('event')->all())->toBe(['created', 'updated', 'deleted', 'restored'])
        ->and($entries->pluck('causer_id')->unique()->all())->toBe([$actor->id])
        ->and($update->attribute_changes['attributes'])->toMatchArray([
            'price' => '12.00',
            'product_category_id' => $second->id,
        ])
        ->and($update->attribute_changes['old']['price'])->toBe('10.00');
});

it('deletes and restores in bulk, skipping rows already in that state', function (): void {
    $products = Product::factory()->count(3)->create();
    $uuids = $products->pluck('uuid')->all();
    $products->first()->delete();
    $this->actingAs(productActor());

    $this->from('/products')->post('/products/bulk-delete', ['uuids' => $uuids])
        ->assertRedirect('/products')
        ->assertSessionHas('status', '2 products deleted.');
    expect(Product::query()->count())->toBe(0);

    $this->post('/products/bulk-restore', ['uuids' => $uuids])
        ->assertSessionHas('status', '3 products restored.');
    expect(Product::query()->count())->toBe(3);
});

it('caps and validates a bulk selection', function (): void {
    $this->actingAs(productActor());
    $tooMany = array_map(static fn (): string => (string) Str::uuid7(), range(1, 501));

    $this->postJson('/products/bulk-delete', ['uuids' => []])->assertJsonValidationErrors('uuids');
    $this->postJson('/products/bulk-delete', ['uuids' => ['1']])->assertJsonValidationErrors('uuids.0');
    $this->postJson('/products/bulk-restore', ['uuids' => $tooMany])->assertJsonValidationErrors('uuids');
});

it('searches every word and treats wildcards literally', function (): void {
    Product::factory()->create(['product_name' => 'Qxair mover', 'product_description' => 'Heavy duty', 'unit' => 'EA']);
    Product::factory()->create(['product_name' => 'Qxair scrubber', 'product_description' => null, 'unit' => 'DAY']);
    $this->actingAs(productActor());

    expect(productNames('?search=qxair+heavy'))->toBe(['Qxair mover'])
        ->and(productNames('?search=qxair+day'))->toBe(['Qxair scrubber'])
        ->and(productNames('?search=%25'))->toBe([]);
});

it('filters by category and by trash, and sorts by an allowed column', function (): void {
    $tools = CategoryProduct::factory()->create(['category_product_name' => 'Qxtools']);
    $admin = CategoryProduct::factory()->create(['category_product_name' => 'Qxadmin']);
    Product::factory()->for($tools, 'category')->create(['product_name' => 'Qxb', 'price' => '5']);
    Product::factory()->for($admin, 'category')->create(['product_name' => 'Qxa', 'price' => '20']);
    Product::factory()->for($tools, 'category')->create(['product_name' => 'Qxdeleted'])->delete();
    $this->actingAs(productActor());

    expect(productNames())->toBe(['Qxa', 'Qxb'])
        ->and(productNames('?sort=-price'))->toBe(['Qxa', 'Qxb'])
        ->and(productNames('?sort=price'))->toBe(['Qxb', 'Qxa'])
        ->and(productNames('?sort=category'))->toBe(['Qxa', 'Qxb'])
        ->and(productNames('?sort=-category'))->toBe(['Qxb', 'Qxa'])
        ->and(productNames("?filter[category]={$tools->uuid}"))->toBe(['Qxb'])
        ->and(productNames("?category={$tools->uuid}&trashed=1"))->toBe(['Qxdeleted']);

    $this->get('/products?per_page=1&page=2')
        ->assertInertia(fn (Assert $page) => $page
            ->where('products.per_page', 1)
            ->where('products.current_page', 2)
            ->where('products.total', 2)
            ->where('products.data.0.product_name', 'Qxb'));

    $this->getJson('/products?sort=id')->assertJsonValidationErrors('sort');
    $this->getJson('/products?category=1')->assertJsonValidationErrors('category');
    $this->getJson('/products?per_page=101')->assertJsonValidationErrors('per_page');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(productActor());

    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/products?per_page=100')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    Product::factory()->create();
    $this->actingAs(productActor(), 'sanctum');
    $countQueries(); // warms the permission cache, which is not what is measured
    $one = $countQueries();

    Product::factory()->count(20)->create();

    expect($countQueries())->toBe($one);
});

it('accepts every seeded row as valid input for an edit', function (): void {
    $this->seed([CategoryProductSeeder::class, ProductSeeder::class]);

    $rules = array_diff_key(ProductValidation::rules(partial: true), ['category_uuid' => true]);
    $invalid = [];

    foreach (Product::query()->withCategory()->get() as $product) {
        $payload = ProductData::fromModel($product)->toArray();

        if (Validator::make($payload, $rules)->fails()) {
            $invalid[] = $product->product_name;
        }
    }

    expect($invalid)->toBe([]);
});

it('grants the product permissions to the administrator on a fresh install', function (): void {
    $this->seed(RolePermissionSeeder::class);

    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');

    foreach (productPermissions() as $permission) {
        expect($admin->can($permission->value))->toBeTrue($permission->value);
    }
});
