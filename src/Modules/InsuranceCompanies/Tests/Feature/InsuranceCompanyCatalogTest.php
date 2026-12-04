<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\InsuranceCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\InsuranceCompanies\Data\InsuranceCompanyData;
use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Modules\InsuranceCompanies\Support\InsuranceCompanyValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function insuranceCompanyPermissions(): array
{
    return [
        PermissionName::ViewAnyInsuranceCompany,
        PermissionName::ViewInsuranceCompany,
        PermissionName::CreateInsuranceCompany,
        PermissionName::UpdateInsuranceCompany,
        PermissionName::DeleteInsuranceCompany,
        PermissionName::RestoreInsuranceCompany,
        PermissionName::BulkDeleteInsuranceCompany,
        PermissionName::BulkRestoreInsuranceCompany,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function insuranceCompanyActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? insuranceCompanyPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function insuranceCompanyNames(string $query = ''): array
{
    $names = [];

    test()->get('/insurance-companies'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('InsuranceCompanies/Index', false);
            $names = array_column($page->toArray()['props']['companies']['data'], 'insurance_company_name');
        });

    return $names;
}

dataset('insuranceCompany routes', [
    'index' => ['GET', '/insurance-companies', PermissionName::ViewAnyInsuranceCompany],
    'create' => ['GET', '/insurance-companies/create', PermissionName::CreateInsuranceCompany],
    'store' => ['POST', '/insurance-companies', PermissionName::CreateInsuranceCompany],
    'bulk delete' => ['POST', '/insurance-companies/bulk-delete', PermissionName::BulkDeleteInsuranceCompany],
    'bulk restore' => ['POST', '/insurance-companies/bulk-restore', PermissionName::BulkRestoreInsuranceCompany],
    'show' => ['GET', '/insurance-companies/{uuid}', PermissionName::ViewInsuranceCompany],
    'edit' => ['GET', '/insurance-companies/{uuid}/edit', PermissionName::UpdateInsuranceCompany],
    'update' => ['PUT', '/insurance-companies/{uuid}', PermissionName::UpdateInsuranceCompany],
    'destroy' => ['DELETE', '/insurance-companies/{uuid}', PermissionName::DeleteInsuranceCompany],
    'restore' => ['PATCH', '/insurance-companies/{uuid}/restore', PermissionName::RestoreInsuranceCompany],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', InsuranceCompany::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('insuranceCompany routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        insuranceCompanyPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = InsuranceCompany::factory()->create();

    $this->actingAs(insuranceCompanyActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(InsuranceCompany::query()->count())->toBe(1);
})->with('insuranceCompany routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(insuranceCompanyActor());

    $this->get('/insurance-companies/1')->assertNotFound();
    $this->get('/insurance-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/insurance-companies/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/insurance-companies/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/insurance-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/insurance-companies/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = insuranceCompanyActor();

    $response = $this->actingAs($actor)->post('/insurance-companies', [
        'insurance_company_name' => '  Qxalpha    Record ',
        'phone' => '(888) 735-4611',
        'email' => 'Info@Example.COM',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'user_id' => User::factory()->create()->id,
    ]);

    $record = InsuranceCompany::query()->sole();

    $response->assertRedirect("/insurance-companies/{$record->uuid}");
    expect($record->insurance_company_name)->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000')
        ->and($record->phone)->toBe('+18887354611')
        ->and($record->email)->toBe('info@example.com')
        ->and($record->user_id)->toBe($actor->id);
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(insuranceCompanyActor())
        ->postJson('/insurance-companies', ['insurance_company_name' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(InsuranceCompany::query()->count())->toBe(0);
})->with([
    'missing name' => [['insurance_company_name' => ''], 'insurance_company_name'],
    'name too long' => [['insurance_company_name' => str_repeat('a', 256)], 'insurance_company_name'],
    'bad address' => [['address' => str_repeat('a', 1001)], 'address'],
    'bad phone' => [['phone' => '12345'], 'phone'],
    'bad email' => [['email' => 'consultar@'], 'email'],
    'bad website' => [['website' => 'javascript:alert(1)'], 'website'],
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(insuranceCompanyActor());
    $record = InsuranceCompany::factory()->create(['insurance_company_name' => 'Qxalpha Record']);

    $this->postJson('/insurance-companies', ['insurance_company_name' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('insurance_company_name');

    $record->delete();

    $this->postJson('/insurance-companies', ['insurance_company_name' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('insurance_company_name');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(insuranceCompanyActor());
    $record = InsuranceCompany::factory()->create(['insurance_company_name' => 'Qxalpha']);

    $this->put("/insurance-companies/{$record->uuid}", [
        'insurance_company_name' => 'Qxalpha',
        'address' => 'Updated value',
    ])->assertRedirect("/insurance-companies/{$record->uuid}");

    expect($record->fresh()->getRawOriginal('address'))->toBe('Updated value')
        ->and($record->fresh()->insurance_company_name)->toBe('Qxalpha');

    $this->putJson("/insurance-companies/{$record->uuid}", ['insurance_company_name' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('insurance_company_name');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = insuranceCompanyActor();
    $this->actingAs($actor);
    $record = InsuranceCompany::factory()->create();

    $this->delete("/insurance-companies/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/insurance-companies/{$record->uuid}")->assertNotFound();

    $this->patch("/insurance-companies/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/insurance-companies/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(insuranceCompanyActor());
    $records = InsuranceCompany::factory()->count(3)->create();

    $this->post('/insurance-companies/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 insurance companies deleted.');
    expect(InsuranceCompany::query()->count())->toBe(1);

    $this->post('/insurance-companies/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 insurance companies restored.');
    expect(InsuranceCompany::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(insuranceCompanyActor());
    $uuid = InsuranceCompany::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/insurance-companies/bulk-delete', '/insurance-companies/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(insuranceCompanyActor());
    InsuranceCompany::factory()->create(['insurance_company_name' => 'Qxalpha']);
    InsuranceCompany::factory()->create(['insurance_company_name' => 'Qxzulu']);
    InsuranceCompany::factory()->create(['insurance_company_name' => 'Qxgone'])->delete();

    expect(insuranceCompanyNames())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(insuranceCompanyNames('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(insuranceCompanyNames('?search=%25'))->toBe([])
        ->and(insuranceCompanyNames('?sort=-insurance_company_name'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(insuranceCompanyNames('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(insuranceCompanyNames('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(insuranceCompanyActor())
        ->getJson('/insurance-companies?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(insuranceCompanyActor());
    $record = InsuranceCompany::factory()->create();

    expect(array_keys(InsuranceCompanyData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(insuranceCompanyActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/insurance-companies')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    InsuranceCompany::factory()->create(['user_id' => User::factory()]);
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    InsuranceCompany::factory()->count(10)->create(['user_id' => User::factory()]);

    expect($count())->toBe($single);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(InsuranceCompanySeeder::class);
    $records = InsuranceCompany::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            InsuranceCompanyValidation::normalize(InsuranceCompanyData::fromModel($record)->toArray()),
            InsuranceCompanyValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->insurance_company_name);
    }
});
