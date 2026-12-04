<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\MortgageCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\MortgageCompanies\Data\MortgageCompanyData;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Modules\MortgageCompanies\Support\MortgageCompanyValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function mortgageCompanyPermissions(): array
{
    return [
        PermissionName::ViewAnyMortgageCompany,
        PermissionName::ViewMortgageCompany,
        PermissionName::CreateMortgageCompany,
        PermissionName::UpdateMortgageCompany,
        PermissionName::DeleteMortgageCompany,
        PermissionName::RestoreMortgageCompany,
        PermissionName::BulkDeleteMortgageCompany,
        PermissionName::BulkRestoreMortgageCompany,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function mortgageCompanyActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? mortgageCompanyPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function mortgageCompanyNames(string $query = ''): array
{
    $names = [];

    test()->get('/mortgage-companies'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('MortgageCompanies/Index', false);
            $names = array_column($page->toArray()['props']['mortgageCompanies']['data'], 'mortgage_company_name');
        });

    return $names;
}

dataset('mortgageCompany routes', [
    'index' => ['GET', '/mortgage-companies', PermissionName::ViewAnyMortgageCompany],
    'create' => ['GET', '/mortgage-companies/create', PermissionName::CreateMortgageCompany],
    'store' => ['POST', '/mortgage-companies', PermissionName::CreateMortgageCompany],
    'bulk delete' => ['POST', '/mortgage-companies/bulk-delete', PermissionName::BulkDeleteMortgageCompany],
    'bulk restore' => ['POST', '/mortgage-companies/bulk-restore', PermissionName::BulkRestoreMortgageCompany],
    'show' => ['GET', '/mortgage-companies/{uuid}', PermissionName::ViewMortgageCompany],
    'edit' => ['GET', '/mortgage-companies/{uuid}/edit', PermissionName::UpdateMortgageCompany],
    'update' => ['PUT', '/mortgage-companies/{uuid}', PermissionName::UpdateMortgageCompany],
    'destroy' => ['DELETE', '/mortgage-companies/{uuid}', PermissionName::DeleteMortgageCompany],
    'restore' => ['PATCH', '/mortgage-companies/{uuid}/restore', PermissionName::RestoreMortgageCompany],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', MortgageCompany::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('mortgageCompany routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        mortgageCompanyPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = MortgageCompany::factory()->create();

    $this->actingAs(mortgageCompanyActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(MortgageCompany::query()->count())->toBe(1);
})->with('mortgageCompany routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(mortgageCompanyActor());

    $this->get('/mortgage-companies/1')->assertNotFound();
    $this->get('/mortgage-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/mortgage-companies/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/mortgage-companies/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/mortgage-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/mortgage-companies/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = mortgageCompanyActor();

    $response = $this->actingAs($actor)->post('/mortgage-companies', [
        'mortgage_company_name' => '  Qxalpha    Record ',
        'phone' => '(888) 735-4611',
        'email' => 'Info@Example.COM',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'user_id' => User::factory()->create()->id,
    ]);

    $record = MortgageCompany::query()->sole();

    $response->assertRedirect("/mortgage-companies/{$record->uuid}");
    expect($record->mortgage_company_name)->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000')
        ->and($record->phone)->toBe('+18887354611')
        ->and($record->email)->toBe('info@example.com')
        ->and($record->user_id)->toBe($actor->id);
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(mortgageCompanyActor())
        ->postJson('/mortgage-companies', ['mortgage_company_name' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(MortgageCompany::query()->count())->toBe(0);
})->with([
    'missing name' => [['mortgage_company_name' => ''], 'mortgage_company_name'],
    'name too long' => [['mortgage_company_name' => str_repeat('a', 256)], 'mortgage_company_name'],
    'bad address' => [['address' => str_repeat('a', 1001)], 'address'],
    'bad phone' => [['phone' => '12345'], 'phone'],
    'bad email' => [['email' => 'consultar@'], 'email'],
    'bad website' => [['website' => 'javascript:alert(1)'], 'website'],
    'bad source_url' => [['source_url' => 'javascript:alert(1)'], 'source_url'],
    'bad verified_at' => [['verified_at' => '2999-01-01'], 'verified_at'],
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(mortgageCompanyActor());
    $record = MortgageCompany::factory()->create(['mortgage_company_name' => 'Qxalpha Record']);

    $this->postJson('/mortgage-companies', ['mortgage_company_name' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mortgage_company_name');

    $record->delete();

    $this->postJson('/mortgage-companies', ['mortgage_company_name' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mortgage_company_name');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(mortgageCompanyActor());
    $record = MortgageCompany::factory()->create(['mortgage_company_name' => 'Qxalpha']);

    $this->put("/mortgage-companies/{$record->uuid}", [
        'mortgage_company_name' => 'Qxalpha',
        'address' => 'Updated value',
    ])->assertRedirect("/mortgage-companies/{$record->uuid}");

    expect($record->fresh()->getRawOriginal('address'))->toBe('Updated value')
        ->and($record->fresh()->mortgage_company_name)->toBe('Qxalpha');

    $this->putJson("/mortgage-companies/{$record->uuid}", ['mortgage_company_name' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('mortgage_company_name');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = mortgageCompanyActor();
    $this->actingAs($actor);
    $record = MortgageCompany::factory()->create();

    $this->delete("/mortgage-companies/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/mortgage-companies/{$record->uuid}")->assertNotFound();

    $this->patch("/mortgage-companies/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/mortgage-companies/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(mortgageCompanyActor());
    $records = MortgageCompany::factory()->count(3)->create();

    $this->post('/mortgage-companies/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 mortgage companies deleted.');
    expect(MortgageCompany::query()->count())->toBe(1);

    $this->post('/mortgage-companies/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 mortgage companies restored.');
    expect(MortgageCompany::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(mortgageCompanyActor());
    $uuid = MortgageCompany::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/mortgage-companies/bulk-delete', '/mortgage-companies/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(mortgageCompanyActor());
    MortgageCompany::factory()->create(['mortgage_company_name' => 'Qxalpha']);
    MortgageCompany::factory()->create(['mortgage_company_name' => 'Qxzulu']);
    MortgageCompany::factory()->create(['mortgage_company_name' => 'Qxgone'])->delete();

    expect(mortgageCompanyNames())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(mortgageCompanyNames('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(mortgageCompanyNames('?search=%25'))->toBe([])
        ->and(mortgageCompanyNames('?sort=-mortgage_company_name'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(mortgageCompanyNames('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(mortgageCompanyNames('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(mortgageCompanyActor())
        ->getJson('/mortgage-companies?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(mortgageCompanyActor());
    $record = MortgageCompany::factory()->create();

    expect(array_keys(MortgageCompanyData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(mortgageCompanyActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/mortgage-companies')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    MortgageCompany::factory()->create(['user_id' => User::factory()]);
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    MortgageCompany::factory()->count(10)->create(['user_id' => User::factory()]);

    expect($count())->toBe($single);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(MortgageCompanySeeder::class);
    $records = MortgageCompany::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            MortgageCompanyValidation::normalize(MortgageCompanyData::fromModel($record)->toArray()),
            MortgageCompanyValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->mortgage_company_name);
    }
});
