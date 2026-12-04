<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\CauseOfLosses\Models\CauseOfLoss;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function causeOfLossApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function causeOfLossApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_CAUSE_OF_LOSS'),
    ));
}

dataset('causeOfLoss api routes', [
    'index' => ['GET', '/api/cause-of-losses', PermissionName::ViewAnyCauseOfLoss],
    'store' => ['POST', '/api/cause-of-losses', PermissionName::CreateCauseOfLoss],
    'bulk delete' => ['POST', '/api/cause-of-losses/bulk-delete', PermissionName::BulkDeleteCauseOfLoss],
    'bulk restore' => ['POST', '/api/cause-of-losses/bulk-restore', PermissionName::BulkRestoreCauseOfLoss],
    'show' => ['GET', '/api/cause-of-losses/{uuid}', PermissionName::ViewCauseOfLoss],
    'update' => ['PUT', '/api/cause-of-losses/{uuid}', PermissionName::UpdateCauseOfLoss],
    'patch' => ['PATCH', '/api/cause-of-losses/{uuid}', PermissionName::UpdateCauseOfLoss],
    'destroy' => ['DELETE', '/api/cause-of-losses/{uuid}', PermissionName::DeleteCauseOfLoss],
    'restore' => ['POST', '/api/cause-of-losses/{uuid}/restore', PermissionName::RestoreCauseOfLoss],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', CauseOfLoss::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('causeOfLoss api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(causeOfLossApiUser(array_values(array_filter(
        causeOfLossApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = CauseOfLoss::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('causeOfLoss api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = causeOfLossApiUser(causeOfLossApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/cause-of-losses', ['cause_loss_name' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.cause_loss_name', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    $this->getJson('/api/cause-of-losses?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/cause-of-losses/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/cause-of-losses/{$uuid}", ['cause_loss_name' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.cause_loss_name', 'Qxbeta');

    $this->deleteJson("/api/cause-of-losses/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/cause-of-losses/{$uuid}")->assertNotFound();
    $this->getJson('/api/cause-of-losses?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/cause-of-losses/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/cause-of-losses/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/cause-of-losses/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(causeOfLossApiUser(causeOfLossApiPermissions()));
    CauseOfLoss::factory()->create(['cause_loss_name' => 'Qxalpha']);

    $this->postJson('/api/cause-of-losses', [])->assertUnprocessable()->assertJsonValidationErrors('cause_loss_name');
    $this->postJson('/api/cause-of-losses', ['cause_loss_name' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cause_loss_name');
    $this->getJson('/api/cause-of-losses/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/cause-of-losses/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/cause-of-losses/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = CauseOfLoss::factory()->create(['cause_loss_name' => 'Qxalpha']);
    $record->delete();
    $other = CauseOfLoss::factory()->create(['cause_loss_name' => 'Qxbeta']);
    $this->actingAs(causeOfLossApiUser([PermissionName::UpdateCauseOfLoss]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/cause-of-losses/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/cause-of-losses/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/cause-of-losses/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/cause-of-losses/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(causeOfLossApiUser([PermissionName::ViewAnyCauseOfLoss]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('rejects a phone probe on a catalogue without phones', function (): void {
    Sanctum::actingAs(causeOfLossApiUser([PermissionName::CreateCauseOfLoss]));

    $this->getJson('/api/cause-of-losses/availability?field=phone&value=8887354611')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/cause-of-losses'])->toHaveKeys(['get', 'post'])
        ->and($paths['/cause-of-losses/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/cause-of-losses/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/cause-of-losses/availability'])->toHaveKey('get');
});
