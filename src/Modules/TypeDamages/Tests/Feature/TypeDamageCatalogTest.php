<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\TypeDamageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\TypeDamages\Data\TypeDamageData;
use Modules\TypeDamages\Models\TypeDamage;
use Modules\TypeDamages\Support\TypeDamageValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function typeDamagePermissions(): array
{
    return [
        PermissionName::ViewAnyTypeDamage,
        PermissionName::ViewTypeDamage,
        PermissionName::CreateTypeDamage,
        PermissionName::UpdateTypeDamage,
        PermissionName::DeleteTypeDamage,
        PermissionName::RestoreTypeDamage,
        PermissionName::BulkDeleteTypeDamage,
        PermissionName::BulkRestoreTypeDamage,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function typeDamageActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? typeDamagePermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function typeDamageNames(string $query = ''): array
{
    $names = [];

    test()->get('/type-damages'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('TypeDamages/Index', false);
            $names = array_column($page->toArray()['props']['typeDamages']['data'], 'type_damage_name');
        });

    return $names;
}

dataset('typeDamage routes', [
    'index' => ['GET', '/type-damages', PermissionName::ViewAnyTypeDamage],
    'create' => ['GET', '/type-damages/create', PermissionName::CreateTypeDamage],
    'store' => ['POST', '/type-damages', PermissionName::CreateTypeDamage],
    'bulk delete' => ['POST', '/type-damages/bulk-delete', PermissionName::BulkDeleteTypeDamage],
    'bulk restore' => ['POST', '/type-damages/bulk-restore', PermissionName::BulkRestoreTypeDamage],
    'show' => ['GET', '/type-damages/{uuid}', PermissionName::ViewTypeDamage],
    'edit' => ['GET', '/type-damages/{uuid}/edit', PermissionName::UpdateTypeDamage],
    'update' => ['PUT', '/type-damages/{uuid}', PermissionName::UpdateTypeDamage],
    'destroy' => ['DELETE', '/type-damages/{uuid}', PermissionName::DeleteTypeDamage],
    'restore' => ['PATCH', '/type-damages/{uuid}/restore', PermissionName::RestoreTypeDamage],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', TypeDamage::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('typeDamage routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        typeDamagePermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = TypeDamage::factory()->create();

    $this->actingAs(typeDamageActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(TypeDamage::query()->count())->toBe(1);
})->with('typeDamage routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(typeDamageActor());

    $this->get('/type-damages/1')->assertNotFound();
    $this->get('/type-damages/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/type-damages/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/type-damages/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/type-damages/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/type-damages/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = typeDamageActor();

    $response = $this->actingAs($actor)->post('/type-damages', [
        'type_damage_name' => '  Qxalpha    Record ',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
    ]);

    $record = TypeDamage::query()->sole();

    $response->assertRedirect("/type-damages/{$record->uuid}");
    expect($record->type_damage_name)->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000');
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(typeDamageActor())
        ->postJson('/type-damages', ['type_damage_name' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(TypeDamage::query()->count())->toBe(0);
})->with([
    'missing name' => [['type_damage_name' => ''], 'type_damage_name'],
    'name too long' => [['type_damage_name' => str_repeat('a', 256)], 'type_damage_name'],
    'bad description' => [['description' => str_repeat('a', 2001)], 'description'],
    'bad severity' => [['severity' => 'extreme'], 'severity'],
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(typeDamageActor());
    $record = TypeDamage::factory()->create(['type_damage_name' => 'Qxalpha Record']);

    $this->postJson('/type-damages', ['type_damage_name' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('type_damage_name');

    $record->delete();

    $this->postJson('/type-damages', ['type_damage_name' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('type_damage_name');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(typeDamageActor());
    $record = TypeDamage::factory()->create(['type_damage_name' => 'Qxalpha']);

    $this->put("/type-damages/{$record->uuid}", [
        'type_damage_name' => 'Qxalpha',
        'description' => 'Updated value',
    ])->assertRedirect("/type-damages/{$record->uuid}");

    expect($record->fresh()->getRawOriginal('description'))->toBe('Updated value')
        ->and($record->fresh()->type_damage_name)->toBe('Qxalpha');

    $this->putJson("/type-damages/{$record->uuid}", ['type_damage_name' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('type_damage_name');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = typeDamageActor();
    $this->actingAs($actor);
    $record = TypeDamage::factory()->create();

    $this->delete("/type-damages/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/type-damages/{$record->uuid}")->assertNotFound();

    $this->patch("/type-damages/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/type-damages/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(typeDamageActor());
    $records = TypeDamage::factory()->count(3)->create();

    $this->post('/type-damages/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 types of damage deleted.');
    expect(TypeDamage::query()->count())->toBe(1);

    $this->post('/type-damages/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 types of damage restored.');
    expect(TypeDamage::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(typeDamageActor());
    $uuid = TypeDamage::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/type-damages/bulk-delete', '/type-damages/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(typeDamageActor());
    TypeDamage::factory()->create(['type_damage_name' => 'Qxalpha']);
    TypeDamage::factory()->create(['type_damage_name' => 'Qxzulu']);
    TypeDamage::factory()->create(['type_damage_name' => 'Qxgone'])->delete();

    expect(typeDamageNames())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(typeDamageNames('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(typeDamageNames('?search=%25'))->toBe([])
        ->and(typeDamageNames('?sort=-type_damage_name'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(typeDamageNames('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(typeDamageNames('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(typeDamageActor())
        ->getJson('/type-damages?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(typeDamageActor());
    $record = TypeDamage::factory()->create();

    expect(array_keys(TypeDamageData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(typeDamageActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/type-damages')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    TypeDamage::factory()->create();
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    TypeDamage::factory()->count(10)->create();

    expect($count())->toBe($single);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(TypeDamageSeeder::class);
    $records = TypeDamage::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            TypeDamageValidation::normalize(TypeDamageData::fromModel($record)->toArray()),
            TypeDamageValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->type_damage_name);
    }
});
