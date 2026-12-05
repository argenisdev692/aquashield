<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\EmailData\Models\EmailData;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function emailDataApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function emailDataApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_EMAIL_DATA'),
    ));
}

dataset('emailData api routes', [
    'index' => ['GET', '/api/email-data', PermissionName::ViewAnyEmailData],
    'store' => ['POST', '/api/email-data', PermissionName::CreateEmailData],
    'bulk delete' => ['POST', '/api/email-data/bulk-delete', PermissionName::BulkDeleteEmailData],
    'bulk restore' => ['POST', '/api/email-data/bulk-restore', PermissionName::BulkRestoreEmailData],
    'show' => ['GET', '/api/email-data/{uuid}', PermissionName::ViewEmailData],
    'update' => ['PUT', '/api/email-data/{uuid}', PermissionName::UpdateEmailData],
    'patch' => ['PATCH', '/api/email-data/{uuid}', PermissionName::UpdateEmailData],
    'destroy' => ['DELETE', '/api/email-data/{uuid}', PermissionName::DeleteEmailData],
    'restore' => ['POST', '/api/email-data/{uuid}/restore', PermissionName::RestoreEmailData],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', EmailData::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('emailData api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(emailDataApiUser(array_values(array_filter(
        emailDataApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = EmailData::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('emailData api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = emailDataApiUser(emailDataApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/email-data', ['email' => 'qxalpha@example.com'])
        ->assertCreated()
        ->assertJsonPath('data.email', 'qxalpha@example.com')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    expect(EmailData::query()->where('uuid', $uuid)->sole()->user_id)->toBe($user->id);

    $this->getJson('/api/email-data?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/email-data/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/email-data/{$uuid}", ['email' => 'qxbeta@example.com'])
        ->assertOk()
        ->assertJsonPath('data.email', 'qxbeta@example.com');

    $this->deleteJson("/api/email-data/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/email-data/{$uuid}")->assertNotFound();
    $this->getJson('/api/email-data?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/email-data/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/email-data/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/email-data/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(emailDataApiUser(emailDataApiPermissions()));
    EmailData::factory()->create(['email' => 'qxalpha@example.com']);

    $this->postJson('/api/email-data', [])->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson('/api/email-data', ['email' => 'QXALPHA@EXAMPLE.COM'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
    $this->getJson('/api/email-data/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/email-data/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/email-data/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = EmailData::factory()->create(['email' => 'qxalpha@example.com']);
    $record->delete();
    $other = EmailData::factory()->create(['email' => 'qxbeta@example.com']);
    $this->actingAs(emailDataApiUser([PermissionName::UpdateEmailData]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/email-data/availability?field=name&value=qxALPHA@example.com")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/email-data/availability?field=name&value=qxbeta@example.com&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/email-data/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/email-data/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(emailDataApiUser([PermissionName::ViewAnyEmailData]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('warns about a shared phone without blocking the save', function (): void {
    Sanctum::actingAs(emailDataApiUser(emailDataApiPermissions()));
    EmailData::factory()->create(['email' => 'qxalpha@example.com', 'phone' => '+18887354611']);

    $this->getJson('/api/email-data/availability?field=phone&value='.urlencode('(888) 735-4611'))
        ->assertOk()
        ->assertJson([
            'available' => false,
            'blocking' => false,
            'message' => 'Also used by qxalpha@example.com. You can still save.',
        ]);

    $this->postJson('/api/email-data', ['email' => 'qxbeta@example.com', 'phone' => '(888) 735-4611'])->assertCreated();
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/email-data'])->toHaveKeys(['get', 'post'])
        ->and($paths['/email-data/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/email-data/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/email-data/availability'])->toHaveKey('get');
});
