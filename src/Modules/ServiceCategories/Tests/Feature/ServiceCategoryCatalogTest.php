<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\ServiceCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\ServiceCategories\Data\ServiceCategoryData;
use Modules\ServiceCategories\Models\ServiceCategory;
use Modules\ServiceCategories\Support\ServiceCategoryValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function serviceCategoryPermissions(): array
{
    return [
        PermissionName::ViewAnyServiceCategory,
        PermissionName::ViewServiceCategory,
        PermissionName::CreateServiceCategory,
        PermissionName::UpdateServiceCategory,
        PermissionName::DeleteServiceCategory,
        PermissionName::RestoreServiceCategory,
        PermissionName::BulkDeleteServiceCategory,
        PermissionName::BulkRestoreServiceCategory,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function serviceCategoryActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? serviceCategoryPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function serviceCategoryNames(string $query = ''): array
{
    $names = [];

    test()->get('/service-categories'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('ServiceCategories/Index', false);
            $names = array_column($page->toArray()['props']['serviceCategories']['data'], 'category');
        });

    return $names;
}

dataset('serviceCategory routes', [
    'index' => ['GET', '/service-categories', PermissionName::ViewAnyServiceCategory],
    'create' => ['GET', '/service-categories/create', PermissionName::CreateServiceCategory],
    'store' => ['POST', '/service-categories', PermissionName::CreateServiceCategory],
    'bulk delete' => ['POST', '/service-categories/bulk-delete', PermissionName::BulkDeleteServiceCategory],
    'bulk restore' => ['POST', '/service-categories/bulk-restore', PermissionName::BulkRestoreServiceCategory],
    'show' => ['GET', '/service-categories/{uuid}', PermissionName::ViewServiceCategory],
    'edit' => ['GET', '/service-categories/{uuid}/edit', PermissionName::UpdateServiceCategory],
    'update' => ['PUT', '/service-categories/{uuid}', PermissionName::UpdateServiceCategory],
    'destroy' => ['DELETE', '/service-categories/{uuid}', PermissionName::DeleteServiceCategory],
    'restore' => ['PATCH', '/service-categories/{uuid}/restore', PermissionName::RestoreServiceCategory],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', ServiceCategory::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('serviceCategory routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        serviceCategoryPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = ServiceCategory::factory()->create();

    $this->actingAs(serviceCategoryActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(ServiceCategory::query()->count())->toBe(1);
})->with('serviceCategory routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(serviceCategoryActor());

    $this->get('/service-categories/1')->assertNotFound();
    $this->get('/service-categories/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/service-categories/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/service-categories/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/service-categories/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/service-categories/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = serviceCategoryActor();

    $response = $this->actingAs($actor)->post('/service-categories', [
        'category' => '  Qxalpha    Record ',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'user_id' => User::factory()->create()->id,
    ]);

    $record = ServiceCategory::query()->sole();

    $response->assertRedirect("/service-categories/{$record->uuid}");
    expect($record->category)->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000')
        ->and($record->user_id)->toBe($actor->id);
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(serviceCategoryActor())
        ->postJson('/service-categories', ['category' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(ServiceCategory::query()->count())->toBe(0);
})->with([
    'missing name' => [['category' => ''], 'category'],
    'name too long' => [['category' => str_repeat('a', 256)], 'category'],
    'bad type' => [['type' => str_repeat('a', 256)], 'type'],
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(serviceCategoryActor());
    $record = ServiceCategory::factory()->create(['category' => 'Qxalpha Record']);

    $this->postJson('/service-categories', ['category' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category');

    $record->delete();

    $this->postJson('/service-categories', ['category' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(serviceCategoryActor());
    $record = ServiceCategory::factory()->create(['category' => 'Qxalpha']);

    $this->put("/service-categories/{$record->uuid}", [
        'category' => 'Qxalpha',
        'type' => 'Updated value',
    ])->assertRedirect("/service-categories/{$record->uuid}");

    expect($record->fresh()->getRawOriginal('type'))->toBe('Updated value')
        ->and($record->fresh()->category)->toBe('Qxalpha');

    $this->putJson("/service-categories/{$record->uuid}", ['category' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = serviceCategoryActor();
    $this->actingAs($actor);
    $record = ServiceCategory::factory()->create();

    $this->delete("/service-categories/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/service-categories/{$record->uuid}")->assertNotFound();

    $this->patch("/service-categories/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/service-categories/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(serviceCategoryActor());
    $records = ServiceCategory::factory()->count(3)->create();

    $this->post('/service-categories/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 service categories deleted.');
    expect(ServiceCategory::query()->count())->toBe(1);

    $this->post('/service-categories/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 service categories restored.');
    expect(ServiceCategory::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(serviceCategoryActor());
    $uuid = ServiceCategory::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/service-categories/bulk-delete', '/service-categories/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(serviceCategoryActor());
    ServiceCategory::factory()->create(['category' => 'Qxalpha']);
    ServiceCategory::factory()->create(['category' => 'Qxzulu']);
    ServiceCategory::factory()->create(['category' => 'Qxgone'])->delete();

    expect(serviceCategoryNames())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(serviceCategoryNames('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(serviceCategoryNames('?search=%25'))->toBe([])
        ->and(serviceCategoryNames('?sort=-category'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(serviceCategoryNames('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(serviceCategoryNames('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(serviceCategoryActor())
        ->getJson('/service-categories?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(serviceCategoryActor());
    $record = ServiceCategory::factory()->create();

    expect(array_keys(ServiceCategoryData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(serviceCategoryActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/service-categories')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    ServiceCategory::factory()->create(['user_id' => User::factory()]);
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    ServiceCategory::factory()->count(10)->create(['user_id' => User::factory()]);

    expect($count())->toBe($single);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(ServiceCategorySeeder::class);
    $records = ServiceCategory::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            ServiceCategoryValidation::normalize(ServiceCategoryData::fromModel($record)->toArray()),
            ServiceCategoryValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->category);
    }
});
