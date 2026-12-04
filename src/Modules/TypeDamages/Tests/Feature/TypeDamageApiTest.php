<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\TypeDamages\Models\TypeDamage;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function typeDamageApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function typeDamageApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_TYPE_DAMAGE'),
    ));
}

dataset('typeDamage api routes', [
    'index' => ['GET', '/api/type-damages', PermissionName::ViewAnyTypeDamage],
    'store' => ['POST', '/api/type-damages', PermissionName::CreateTypeDamage],
    'bulk delete' => ['POST', '/api/type-damages/bulk-delete', PermissionName::BulkDeleteTypeDamage],
    'bulk restore' => ['POST', '/api/type-damages/bulk-restore', PermissionName::BulkRestoreTypeDamage],
    'show' => ['GET', '/api/type-damages/{uuid}', PermissionName::ViewTypeDamage],
    'update' => ['PUT', '/api/type-damages/{uuid}', PermissionName::UpdateTypeDamage],
    'patch' => ['PATCH', '/api/type-damages/{uuid}', PermissionName::UpdateTypeDamage],
    'destroy' => ['DELETE', '/api/type-damages/{uuid}', PermissionName::DeleteTypeDamage],
    'restore' => ['POST', '/api/type-damages/{uuid}/restore', PermissionName::RestoreTypeDamage],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', TypeDamage::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('typeDamage api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(typeDamageApiUser(array_values(array_filter(
        typeDamageApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = TypeDamage::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('typeDamage api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = typeDamageApiUser(typeDamageApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/type-damages', ['type_damage_name' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.type_damage_name', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    $this->getJson('/api/type-damages?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/type-damages/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/type-damages/{$uuid}", ['type_damage_name' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.type_damage_name', 'Qxbeta');

    $this->deleteJson("/api/type-damages/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/type-damages/{$uuid}")->assertNotFound();
    $this->getJson('/api/type-damages?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/type-damages/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/type-damages/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/type-damages/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(typeDamageApiUser(typeDamageApiPermissions()));
    TypeDamage::factory()->create(['type_damage_name' => 'Qxalpha']);

    $this->postJson('/api/type-damages', [])->assertUnprocessable()->assertJsonValidationErrors('type_damage_name');
    $this->postJson('/api/type-damages', ['type_damage_name' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('type_damage_name');
    $this->getJson('/api/type-damages/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/type-damages/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/type-damages/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = TypeDamage::factory()->create(['type_damage_name' => 'Qxalpha']);
    $record->delete();
    $other = TypeDamage::factory()->create(['type_damage_name' => 'Qxbeta']);
    $this->actingAs(typeDamageApiUser([PermissionName::UpdateTypeDamage]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/type-damages/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/type-damages/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/type-damages/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/type-damages/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(typeDamageApiUser([PermissionName::ViewAnyTypeDamage]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('rejects a phone probe on a catalogue without phones', function (): void {
    Sanctum::actingAs(typeDamageApiUser([PermissionName::CreateTypeDamage]));

    $this->getJson('/api/type-damages/availability?field=phone&value=8887354611')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/type-damages'])->toHaveKeys(['get', 'post'])
        ->and($paths['/type-damages/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/type-damages/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/type-damages/availability'])->toHaveKey('get');
});
