<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function claimStatusApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function claimStatusApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_CLAIM_STATU'),
    ));
}

dataset('claimStatus api routes', [
    'index' => ['GET', '/api/claim-statuses', PermissionName::ViewAnyClaimStatus],
    'store' => ['POST', '/api/claim-statuses', PermissionName::CreateClaimStatus],
    'bulk delete' => ['POST', '/api/claim-statuses/bulk-delete', PermissionName::BulkDeleteClaimStatus],
    'bulk restore' => ['POST', '/api/claim-statuses/bulk-restore', PermissionName::BulkRestoreClaimStatus],
    'show' => ['GET', '/api/claim-statuses/{uuid}', PermissionName::ViewClaimStatus],
    'update' => ['PUT', '/api/claim-statuses/{uuid}', PermissionName::UpdateClaimStatus],
    'patch' => ['PATCH', '/api/claim-statuses/{uuid}', PermissionName::UpdateClaimStatus],
    'destroy' => ['DELETE', '/api/claim-statuses/{uuid}', PermissionName::DeleteClaimStatus],
    'restore' => ['POST', '/api/claim-statuses/{uuid}/restore', PermissionName::RestoreClaimStatus],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', ClaimStatus::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('claimStatus api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(claimStatusApiUser(array_values(array_filter(
        claimStatusApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = ClaimStatus::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('claimStatus api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = claimStatusApiUser(claimStatusApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/claim-statuses', ['claim_status_name' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.claim_status_name', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    $this->getJson('/api/claim-statuses?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/claim-statuses/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/claim-statuses/{$uuid}", ['claim_status_name' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.claim_status_name', 'Qxbeta');

    $this->deleteJson("/api/claim-statuses/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/claim-statuses/{$uuid}")->assertNotFound();
    $this->getJson('/api/claim-statuses?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/claim-statuses/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/claim-statuses/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/claim-statuses/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(claimStatusApiUser(claimStatusApiPermissions()));
    ClaimStatus::factory()->create(['claim_status_name' => 'Qxalpha']);

    $this->postJson('/api/claim-statuses', [])->assertUnprocessable()->assertJsonValidationErrors('claim_status_name');
    $this->postJson('/api/claim-statuses', ['claim_status_name' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('claim_status_name');
    $this->getJson('/api/claim-statuses/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/claim-statuses/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/claim-statuses/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = ClaimStatus::factory()->create(['claim_status_name' => 'Qxalpha']);
    $record->delete();
    $other = ClaimStatus::factory()->create(['claim_status_name' => 'Qxbeta']);
    $this->actingAs(claimStatusApiUser([PermissionName::UpdateClaimStatus]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/claim-statuses/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/claim-statuses/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/claim-statuses/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/claim-statuses/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(claimStatusApiUser([PermissionName::ViewAnyClaimStatus]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('rejects a phone probe on a catalogue without phones', function (): void {
    Sanctum::actingAs(claimStatusApiUser([PermissionName::CreateClaimStatus]));

    $this->getJson('/api/claim-statuses/availability?field=phone&value=8887354611')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/claim-statuses'])->toHaveKeys(['get', 'post'])
        ->and($paths['/claim-statuses/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/claim-statuses/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/claim-statuses/availability'])->toHaveKey('get');
});
