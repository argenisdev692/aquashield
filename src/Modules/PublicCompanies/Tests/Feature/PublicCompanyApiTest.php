<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\PublicCompanies\Models\PublicCompany;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function publicCompanyApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function publicCompanyApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_PUBLIC_COMPANY'),
    ));
}

dataset('publicCompany api routes', [
    'index' => ['GET', '/api/public-companies', PermissionName::ViewAnyPublicCompany],
    'store' => ['POST', '/api/public-companies', PermissionName::CreatePublicCompany],
    'bulk delete' => ['POST', '/api/public-companies/bulk-delete', PermissionName::BulkDeletePublicCompany],
    'bulk restore' => ['POST', '/api/public-companies/bulk-restore', PermissionName::BulkRestorePublicCompany],
    'show' => ['GET', '/api/public-companies/{uuid}', PermissionName::ViewPublicCompany],
    'update' => ['PUT', '/api/public-companies/{uuid}', PermissionName::UpdatePublicCompany],
    'patch' => ['PATCH', '/api/public-companies/{uuid}', PermissionName::UpdatePublicCompany],
    'destroy' => ['DELETE', '/api/public-companies/{uuid}', PermissionName::DeletePublicCompany],
    'restore' => ['POST', '/api/public-companies/{uuid}/restore', PermissionName::RestorePublicCompany],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', PublicCompany::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('publicCompany api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(publicCompanyApiUser(array_values(array_filter(
        publicCompanyApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = PublicCompany::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('publicCompany api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = publicCompanyApiUser(publicCompanyApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/public-companies', ['public_company_name' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.public_company_name', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    expect(PublicCompany::query()->where('uuid', $uuid)->sole()->user_id)->toBe($user->id);

    $this->getJson('/api/public-companies?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/public-companies/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/public-companies/{$uuid}", ['public_company_name' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.public_company_name', 'Qxbeta');

    $this->deleteJson("/api/public-companies/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/public-companies/{$uuid}")->assertNotFound();
    $this->getJson('/api/public-companies?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/public-companies/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/public-companies/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/public-companies/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(publicCompanyApiUser(publicCompanyApiPermissions()));
    PublicCompany::factory()->create(['public_company_name' => 'Qxalpha']);

    $this->postJson('/api/public-companies', [])->assertUnprocessable()->assertJsonValidationErrors('public_company_name');
    $this->postJson('/api/public-companies', ['public_company_name' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('public_company_name');
    $this->getJson('/api/public-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/public-companies/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/public-companies/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = PublicCompany::factory()->create(['public_company_name' => 'Qxalpha']);
    $record->delete();
    $other = PublicCompany::factory()->create(['public_company_name' => 'Qxbeta']);
    $this->actingAs(publicCompanyApiUser([PermissionName::UpdatePublicCompany]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/public-companies/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/public-companies/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/public-companies/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/public-companies/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(publicCompanyApiUser([PermissionName::ViewAnyPublicCompany]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('warns about a shared phone without blocking the save', function (): void {
    Sanctum::actingAs(publicCompanyApiUser(publicCompanyApiPermissions()));
    PublicCompany::factory()->create(['public_company_name' => 'Qxalpha', 'phone' => '+18887354611']);

    $this->getJson('/api/public-companies/availability?field=phone&value='.urlencode('(888) 735-4611'))
        ->assertOk()
        ->assertJson([
            'available' => false,
            'blocking' => false,
            'message' => 'Also used by Qxalpha. You can still save.',
        ]);

    $this->postJson('/api/public-companies', ['public_company_name' => 'Qxbeta', 'phone' => '(888) 735-4611'])->assertCreated();
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/public-companies'])->toHaveKeys(['get', 'post'])
        ->and($paths['/public-companies/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/public-companies/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/public-companies/availability'])->toHaveKey('get');
});
