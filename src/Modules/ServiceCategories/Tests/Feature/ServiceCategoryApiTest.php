<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\ServiceCategories\Models\ServiceCategory;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function serviceCategoryApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function serviceCategoryApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_SERVICE_CATEGORY'),
    ));
}

dataset('serviceCategory api routes', [
    'index' => ['GET', '/api/service-categories', PermissionName::ViewAnyServiceCategory],
    'store' => ['POST', '/api/service-categories', PermissionName::CreateServiceCategory],
    'bulk delete' => ['POST', '/api/service-categories/bulk-delete', PermissionName::BulkDeleteServiceCategory],
    'bulk restore' => ['POST', '/api/service-categories/bulk-restore', PermissionName::BulkRestoreServiceCategory],
    'show' => ['GET', '/api/service-categories/{uuid}', PermissionName::ViewServiceCategory],
    'update' => ['PUT', '/api/service-categories/{uuid}', PermissionName::UpdateServiceCategory],
    'patch' => ['PATCH', '/api/service-categories/{uuid}', PermissionName::UpdateServiceCategory],
    'destroy' => ['DELETE', '/api/service-categories/{uuid}', PermissionName::DeleteServiceCategory],
    'restore' => ['POST', '/api/service-categories/{uuid}/restore', PermissionName::RestoreServiceCategory],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', ServiceCategory::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('serviceCategory api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(serviceCategoryApiUser(array_values(array_filter(
        serviceCategoryApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = ServiceCategory::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('serviceCategory api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = serviceCategoryApiUser(serviceCategoryApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/service-categories', ['category' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.category', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    expect(ServiceCategory::query()->where('uuid', $uuid)->sole()->user_id)->toBe($user->id);

    $this->getJson('/api/service-categories?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/service-categories/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/service-categories/{$uuid}", ['category' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.category', 'Qxbeta');

    $this->deleteJson("/api/service-categories/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/service-categories/{$uuid}")->assertNotFound();
    $this->getJson('/api/service-categories?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/service-categories/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/service-categories/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/service-categories/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(serviceCategoryApiUser(serviceCategoryApiPermissions()));
    ServiceCategory::factory()->create(['category' => 'Qxalpha']);

    $this->postJson('/api/service-categories', [])->assertUnprocessable()->assertJsonValidationErrors('category');
    $this->postJson('/api/service-categories', ['category' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('category');
    $this->getJson('/api/service-categories/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/service-categories/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/service-categories/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = ServiceCategory::factory()->create(['category' => 'Qxalpha']);
    $record->delete();
    $other = ServiceCategory::factory()->create(['category' => 'Qxbeta']);
    $this->actingAs(serviceCategoryApiUser([PermissionName::UpdateServiceCategory]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/service-categories/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/service-categories/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/service-categories/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/service-categories/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(serviceCategoryApiUser([PermissionName::ViewAnyServiceCategory]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('rejects a phone probe on a catalogue without phones', function (): void {
    Sanctum::actingAs(serviceCategoryApiUser([PermissionName::CreateServiceCategory]));

    $this->getJson('/api/service-categories/availability?field=phone&value=8887354611')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/service-categories'])->toHaveKeys(['get', 'post'])
        ->and($paths['/service-categories/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/service-categories/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/service-categories/availability'])->toHaveKey('get');
});
