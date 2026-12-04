<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function allianceCompanyApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function allianceCompanyApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_ALLIANCE_COMPANY'),
    ));
}

dataset('allianceCompany api routes', [
    'index' => ['GET', '/api/alliance-companies', PermissionName::ViewAnyAllianceCompany],
    'store' => ['POST', '/api/alliance-companies', PermissionName::CreateAllianceCompany],
    'bulk delete' => ['POST', '/api/alliance-companies/bulk-delete', PermissionName::BulkDeleteAllianceCompany],
    'bulk restore' => ['POST', '/api/alliance-companies/bulk-restore', PermissionName::BulkRestoreAllianceCompany],
    'show' => ['GET', '/api/alliance-companies/{uuid}', PermissionName::ViewAllianceCompany],
    'update' => ['PUT', '/api/alliance-companies/{uuid}', PermissionName::UpdateAllianceCompany],
    'patch' => ['PATCH', '/api/alliance-companies/{uuid}', PermissionName::UpdateAllianceCompany],
    'destroy' => ['DELETE', '/api/alliance-companies/{uuid}', PermissionName::DeleteAllianceCompany],
    'restore' => ['POST', '/api/alliance-companies/{uuid}/restore', PermissionName::RestoreAllianceCompany],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', AllianceCompany::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('allianceCompany api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(allianceCompanyApiUser(array_values(array_filter(
        allianceCompanyApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = AllianceCompany::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('allianceCompany api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = allianceCompanyApiUser(allianceCompanyApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/alliance-companies', ['alliance_company_name' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.alliance_company_name', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    expect(AllianceCompany::query()->where('uuid', $uuid)->sole()->user_id)->toBe($user->id);

    $this->getJson('/api/alliance-companies?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/alliance-companies/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/alliance-companies/{$uuid}", ['alliance_company_name' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.alliance_company_name', 'Qxbeta');

    $this->deleteJson("/api/alliance-companies/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/alliance-companies/{$uuid}")->assertNotFound();
    $this->getJson('/api/alliance-companies?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/alliance-companies/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/alliance-companies/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/alliance-companies/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(allianceCompanyApiUser(allianceCompanyApiPermissions()));
    AllianceCompany::factory()->create(['alliance_company_name' => 'Qxalpha']);

    $this->postJson('/api/alliance-companies', [])->assertUnprocessable()->assertJsonValidationErrors('alliance_company_name');
    $this->postJson('/api/alliance-companies', ['alliance_company_name' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('alliance_company_name');
    $this->getJson('/api/alliance-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/alliance-companies/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/alliance-companies/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = AllianceCompany::factory()->create(['alliance_company_name' => 'Qxalpha']);
    $record->delete();
    $other = AllianceCompany::factory()->create(['alliance_company_name' => 'Qxbeta']);
    $this->actingAs(allianceCompanyApiUser([PermissionName::UpdateAllianceCompany]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/alliance-companies/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/alliance-companies/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/alliance-companies/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/alliance-companies/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(allianceCompanyApiUser([PermissionName::ViewAnyAllianceCompany]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('warns about a shared phone without blocking the save', function (): void {
    Sanctum::actingAs(allianceCompanyApiUser(allianceCompanyApiPermissions()));
    AllianceCompany::factory()->create(['alliance_company_name' => 'Qxalpha', 'phone' => '+18887354611']);

    $this->getJson('/api/alliance-companies/availability?field=phone&value='.urlencode('(888) 735-4611'))
        ->assertOk()
        ->assertJson([
            'available' => false,
            'blocking' => false,
            'message' => 'Also used by Qxalpha. You can still save.',
        ]);

    $this->postJson('/api/alliance-companies', ['alliance_company_name' => 'Qxbeta', 'phone' => '(888) 735-4611'])->assertCreated();
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/alliance-companies'])->toHaveKeys(['get', 'post'])
        ->and($paths['/alliance-companies/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/alliance-companies/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/alliance-companies/availability'])->toHaveKey('get');
});
