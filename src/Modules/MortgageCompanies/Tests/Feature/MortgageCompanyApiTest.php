<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function mortgageCompanyApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function mortgageCompanyApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_MORTGAGE_COMPANY'),
    ));
}

dataset('mortgageCompany api routes', [
    'index' => ['GET', '/api/mortgage-companies', PermissionName::ViewAnyMortgageCompany],
    'store' => ['POST', '/api/mortgage-companies', PermissionName::CreateMortgageCompany],
    'bulk delete' => ['POST', '/api/mortgage-companies/bulk-delete', PermissionName::BulkDeleteMortgageCompany],
    'bulk restore' => ['POST', '/api/mortgage-companies/bulk-restore', PermissionName::BulkRestoreMortgageCompany],
    'show' => ['GET', '/api/mortgage-companies/{uuid}', PermissionName::ViewMortgageCompany],
    'update' => ['PUT', '/api/mortgage-companies/{uuid}', PermissionName::UpdateMortgageCompany],
    'patch' => ['PATCH', '/api/mortgage-companies/{uuid}', PermissionName::UpdateMortgageCompany],
    'destroy' => ['DELETE', '/api/mortgage-companies/{uuid}', PermissionName::DeleteMortgageCompany],
    'restore' => ['POST', '/api/mortgage-companies/{uuid}/restore', PermissionName::RestoreMortgageCompany],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', MortgageCompany::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('mortgageCompany api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(mortgageCompanyApiUser(array_values(array_filter(
        mortgageCompanyApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = MortgageCompany::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('mortgageCompany api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = mortgageCompanyApiUser(mortgageCompanyApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/mortgage-companies', ['mortgage_company_name' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.mortgage_company_name', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    expect(MortgageCompany::query()->where('uuid', $uuid)->sole()->user_id)->toBe($user->id);

    $this->getJson('/api/mortgage-companies?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/mortgage-companies/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/mortgage-companies/{$uuid}", ['mortgage_company_name' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.mortgage_company_name', 'Qxbeta');

    $this->deleteJson("/api/mortgage-companies/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/mortgage-companies/{$uuid}")->assertNotFound();
    $this->getJson('/api/mortgage-companies?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/mortgage-companies/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/mortgage-companies/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/mortgage-companies/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(mortgageCompanyApiUser(mortgageCompanyApiPermissions()));
    MortgageCompany::factory()->create(['mortgage_company_name' => 'Qxalpha']);

    $this->postJson('/api/mortgage-companies', [])->assertUnprocessable()->assertJsonValidationErrors('mortgage_company_name');
    $this->postJson('/api/mortgage-companies', ['mortgage_company_name' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mortgage_company_name');
    $this->getJson('/api/mortgage-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/mortgage-companies/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/mortgage-companies/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = MortgageCompany::factory()->create(['mortgage_company_name' => 'Qxalpha']);
    $record->delete();
    $other = MortgageCompany::factory()->create(['mortgage_company_name' => 'Qxbeta']);
    $this->actingAs(mortgageCompanyApiUser([PermissionName::UpdateMortgageCompany]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/mortgage-companies/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/mortgage-companies/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/mortgage-companies/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/mortgage-companies/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(mortgageCompanyApiUser([PermissionName::ViewAnyMortgageCompany]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('warns about a shared phone without blocking the save', function (): void {
    Sanctum::actingAs(mortgageCompanyApiUser(mortgageCompanyApiPermissions()));
    MortgageCompany::factory()->create(['mortgage_company_name' => 'Qxalpha', 'phone' => '+18887354611']);

    $this->getJson('/api/mortgage-companies/availability?field=phone&value='.urlencode('(888) 735-4611'))
        ->assertOk()
        ->assertJson([
            'available' => false,
            'blocking' => false,
            'message' => 'Also used by Qxalpha. You can still save.',
        ]);

    $this->postJson('/api/mortgage-companies', ['mortgage_company_name' => 'Qxbeta', 'phone' => '(888) 735-4611'])->assertCreated();
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/mortgage-companies'])->toHaveKeys(['get', 'post'])
        ->and($paths['/mortgage-companies/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/mortgage-companies/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/mortgage-companies/availability'])->toHaveKey('get');
});
