<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\CategoryProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Products\Data\CategoryProductData;
use Modules\Products\Models\CategoryProduct;
use Modules\Products\Support\CategoryProductValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function categoryProductPermissions(): array
{
    return [
        PermissionName::ViewAnyCategoryProduct,
        PermissionName::ViewCategoryProduct,
        PermissionName::CreateCategoryProduct,
        PermissionName::UpdateCategoryProduct,
        PermissionName::DeleteCategoryProduct,
        PermissionName::RestoreCategoryProduct,
        PermissionName::BulkDeleteCategoryProduct,
        PermissionName::BulkRestoreCategoryProduct,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function categoryProductActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? categoryProductPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function categoryProductNames(string $query = ''): array
{
    $names = [];

    test()->get('/category-products'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('CategoryProducts/Index', false);
            $names = array_column($page->toArray()['props']['categoryProducts']['data'], 'category_product_name');
        });

    return $names;
}

dataset('categoryProduct routes', [
    'index' => ['GET', '/category-products', PermissionName::ViewAnyCategoryProduct],
    'create' => ['GET', '/category-products/create', PermissionName::CreateCategoryProduct],
    'store' => ['POST', '/category-products', PermissionName::CreateCategoryProduct],
    'bulk delete' => ['POST', '/category-products/bulk-delete', PermissionName::BulkDeleteCategoryProduct],
    'bulk restore' => ['POST', '/category-products/bulk-restore', PermissionName::BulkRestoreCategoryProduct],
    'show' => ['GET', '/category-products/{uuid}', PermissionName::ViewCategoryProduct],
    'edit' => ['GET', '/category-products/{uuid}/edit', PermissionName::UpdateCategoryProduct],
    'update' => ['PUT', '/category-products/{uuid}', PermissionName::UpdateCategoryProduct],
    'destroy' => ['DELETE', '/category-products/{uuid}', PermissionName::DeleteCategoryProduct],
    'restore' => ['PATCH', '/category-products/{uuid}/restore', PermissionName::RestoreCategoryProduct],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', CategoryProduct::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('categoryProduct routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        categoryProductPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = CategoryProduct::factory()->create();

    $this->actingAs(categoryProductActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(CategoryProduct::query()->count())->toBe(1);
})->with('categoryProduct routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(categoryProductActor());

    $this->get('/category-products/1')->assertNotFound();
    $this->get('/category-products/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/category-products/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/category-products/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/category-products/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/category-products/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = categoryProductActor();

    $response = $this->actingAs($actor)->post('/category-products', [
        'category_product_name' => '  Qxalpha    Record ',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
    ]);

    $record = CategoryProduct::query()->sole();

    $response->assertRedirect("/category-products/{$record->uuid}");
    expect($record->category_product_name)->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000');
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(categoryProductActor())
        ->postJson('/category-products', ['category_product_name' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(CategoryProduct::query()->count())->toBe(0);
})->with([
    'missing name' => [['category_product_name' => ''], 'category_product_name'],
    'name too long' => [['category_product_name' => str_repeat('a', 256)], 'category_product_name'],

]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(categoryProductActor());
    $record = CategoryProduct::factory()->create(['category_product_name' => 'Qxalpha Record']);

    $this->postJson('/category-products', ['category_product_name' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category_product_name');

    $record->delete();

    $this->postJson('/category-products', ['category_product_name' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category_product_name');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(categoryProductActor());
    $record = CategoryProduct::factory()->create(['category_product_name' => 'Qxalpha']);

    $this->put("/category-products/{$record->uuid}", [
        'category_product_name' => 'Qxalpha',
    ])->assertRedirect("/category-products/{$record->uuid}");

    $this->putJson("/category-products/{$record->uuid}", ['category_product_name' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category_product_name');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = categoryProductActor();
    $this->actingAs($actor);
    $record = CategoryProduct::factory()->create();

    $this->delete("/category-products/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/category-products/{$record->uuid}")->assertNotFound();

    $this->patch("/category-products/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/category-products/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(categoryProductActor());
    $records = CategoryProduct::factory()->count(3)->create();

    $this->post('/category-products/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 product categories deleted.');
    expect(CategoryProduct::query()->count())->toBe(1);

    $this->post('/category-products/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 product categories restored.');
    expect(CategoryProduct::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(categoryProductActor());
    $uuid = CategoryProduct::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/category-products/bulk-delete', '/category-products/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(categoryProductActor());
    CategoryProduct::factory()->create(['category_product_name' => 'Qxalpha']);
    CategoryProduct::factory()->create(['category_product_name' => 'Qxzulu']);
    CategoryProduct::factory()->create(['category_product_name' => 'Qxgone'])->delete();

    expect(categoryProductNames())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(categoryProductNames('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(categoryProductNames('?search=%25'))->toBe([])
        ->and(categoryProductNames('?sort=-category_product_name'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(categoryProductNames('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(categoryProductNames('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(categoryProductActor())
        ->getJson('/category-products?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(categoryProductActor());
    $record = CategoryProduct::factory()->create();

    expect(array_keys(CategoryProductData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(categoryProductActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/category-products')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    CategoryProduct::factory()->create();
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    CategoryProduct::factory()->count(10)->create();

    expect($count())->toBe($single);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(CategoryProductSeeder::class);
    $records = CategoryProduct::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            CategoryProductValidation::normalize(CategoryProductData::fromModel($record)->toArray()),
            CategoryProductValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->category_product_name);
    }
});
