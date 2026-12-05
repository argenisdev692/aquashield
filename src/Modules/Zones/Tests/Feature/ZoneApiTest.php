<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\Zones\Models\Zone;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function zoneApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function zoneApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_ZONE'),
    ));
}

dataset('zone api routes', [
    'index' => ['GET', '/api/zones', PermissionName::ViewAnyZone],
    'store' => ['POST', '/api/zones', PermissionName::CreateZone],
    'bulk delete' => ['POST', '/api/zones/bulk-delete', PermissionName::BulkDeleteZone],
    'bulk restore' => ['POST', '/api/zones/bulk-restore', PermissionName::BulkRestoreZone],
    'show' => ['GET', '/api/zones/{uuid}', PermissionName::ViewZone],
    'update' => ['PUT', '/api/zones/{uuid}', PermissionName::UpdateZone],
    'patch' => ['PATCH', '/api/zones/{uuid}', PermissionName::UpdateZone],
    'destroy' => ['DELETE', '/api/zones/{uuid}', PermissionName::DeleteZone],
    'restore' => ['POST', '/api/zones/{uuid}/restore', PermissionName::RestoreZone],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', Zone::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('zone api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(zoneApiUser(array_values(array_filter(
        zoneApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = Zone::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('zone api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = zoneApiUser(zoneApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/zones', ['zone_name' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.zone_name', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    expect(Zone::query()->where('uuid', $uuid)->sole()->user_id)->toBe($user->id);

    $this->getJson('/api/zones?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/zones/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/zones/{$uuid}", ['zone_name' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.zone_name', 'Qxbeta');

    $this->deleteJson("/api/zones/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/zones/{$uuid}")->assertNotFound();
    $this->getJson('/api/zones?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/zones/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/zones/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/zones/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(zoneApiUser(zoneApiPermissions()));
    Zone::factory()->create(['zone_name' => 'Qxalpha']);

    $this->postJson('/api/zones', [])->assertUnprocessable()->assertJsonValidationErrors('zone_name');
    $this->postJson('/api/zones', ['zone_name' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('zone_name');
    $this->getJson('/api/zones/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/zones/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/zones/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = Zone::factory()->create(['zone_name' => 'Qxalpha']);
    $record->delete();
    $other = Zone::factory()->create(['zone_name' => 'Qxbeta']);
    $this->actingAs(zoneApiUser([PermissionName::UpdateZone]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/zones/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/zones/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/zones/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/zones/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(zoneApiUser([PermissionName::ViewAnyZone]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('rejects a phone probe on a catalogue without phones', function (): void {
    Sanctum::actingAs(zoneApiUser([PermissionName::CreateZone]));

    $this->getJson('/api/zones/availability?field=phone&value=8887354611')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
});

it('filters by type through the API', function (): void {
    Sanctum::actingAs(zoneApiUser([PermissionName::ViewAnyZone]));
    Zone::factory()->create(['zone_name' => 'Qxalpha', 'zone_type' => 'roof']);
    Zone::factory()->create(['zone_name' => 'Qxbeta', 'zone_type' => 'exterior']);

    $this->getJson('/api/zones?zone_type=roof')
        ->assertOk()
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.zone_type', 'roof');
    $this->getJson('/api/zones?zone_type=basement')->assertUnprocessable()->assertJsonValidationErrors('zone_type');
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/zones'])->toHaveKeys(['get', 'post'])
        ->and($paths['/zones/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/zones/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/zones/availability'])->toHaveKey('get');
});
