<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function insuranceCompanyApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function insuranceCompanyApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_INSURANCE_COMPANY'),
    ));
}

dataset('insuranceCompany api routes', [
    'index' => ['GET', '/api/insurance-companies', PermissionName::ViewAnyInsuranceCompany],
    'store' => ['POST', '/api/insurance-companies', PermissionName::CreateInsuranceCompany],
    'bulk delete' => ['POST', '/api/insurance-companies/bulk-delete', PermissionName::BulkDeleteInsuranceCompany],
    'bulk restore' => ['POST', '/api/insurance-companies/bulk-restore', PermissionName::BulkRestoreInsuranceCompany],
    'show' => ['GET', '/api/insurance-companies/{uuid}', PermissionName::ViewInsuranceCompany],
    'update' => ['PUT', '/api/insurance-companies/{uuid}', PermissionName::UpdateInsuranceCompany],
    'patch' => ['PATCH', '/api/insurance-companies/{uuid}', PermissionName::UpdateInsuranceCompany],
    'destroy' => ['DELETE', '/api/insurance-companies/{uuid}', PermissionName::DeleteInsuranceCompany],
    'restore' => ['POST', '/api/insurance-companies/{uuid}/restore', PermissionName::RestoreInsuranceCompany],
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', InsuranceCompany::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('insuranceCompany api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(insuranceCompanyApiUser(array_values(array_filter(
        insuranceCompanyApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = InsuranceCompany::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('insuranceCompany api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = insuranceCompanyApiUser(insuranceCompanyApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/insurance-companies', ['insurance_company_name' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.insurance_company_name', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');

    expect(InsuranceCompany::query()->where('uuid', $uuid)->sole()->user_id)->toBe($user->id);

    $this->getJson('/api/insurance-companies?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/insurance-companies/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/insurance-companies/{$uuid}", ['insurance_company_name' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.insurance_company_name', 'Qxbeta');

    $this->deleteJson("/api/insurance-companies/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/insurance-companies/{$uuid}")->assertNotFound();
    $this->getJson('/api/insurance-companies?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/insurance-companies/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/insurance-companies/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/insurance-companies/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(insuranceCompanyApiUser(insuranceCompanyApiPermissions()));
    InsuranceCompany::factory()->create(['insurance_company_name' => 'Qxalpha']);

    $this->postJson('/api/insurance-companies', [])->assertUnprocessable()->assertJsonValidationErrors('insurance_company_name');
    $this->postJson('/api/insurance-companies', ['insurance_company_name' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('insurance_company_name');
    $this->getJson('/api/insurance-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->putJson('/api/insurance-companies/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->postJson('/api/insurance-companies/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = InsuranceCompany::factory()->create(['insurance_company_name' => 'Qxalpha']);
    $record->delete();
    $other = InsuranceCompany::factory()->create(['insurance_company_name' => 'Qxbeta']);
    $this->actingAs(insuranceCompanyApiUser([PermissionName::UpdateInsuranceCompany]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/insurance-companies/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/insurance-companies/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/insurance-companies/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/insurance-companies/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(insuranceCompanyApiUser([PermissionName::ViewAnyInsuranceCompany]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);

it('warns about a shared phone without blocking the save', function (): void {
    Sanctum::actingAs(insuranceCompanyApiUser(insuranceCompanyApiPermissions()));
    InsuranceCompany::factory()->create(['insurance_company_name' => 'Qxalpha', 'phone' => '+18887354611']);

    $this->getJson('/api/insurance-companies/availability?field=phone&value='.urlencode('(888) 735-4611'))
        ->assertOk()
        ->assertJson([
            'available' => false,
            'blocking' => false,
            'message' => 'Also used by Qxalpha. You can still save.',
        ]);

    $this->postJson('/api/insurance-companies', ['insurance_company_name' => 'Qxbeta', 'phone' => '(888) 735-4611'])->assertCreated();
});

it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/insurance-companies'])->toHaveKeys(['get', 'post'])
        ->and($paths['/insurance-companies/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/insurance-companies/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/insurance-companies/availability'])->toHaveKey('get');
});
