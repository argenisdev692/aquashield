<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\AllianceCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\AllianceCompanies\Data\AllianceCompanyData;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\AllianceCompanies\Support\AllianceCompanyValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function allianceCompanyPermissions(): array
{
    return [
        PermissionName::ViewAnyAllianceCompany,
        PermissionName::ViewAllianceCompany,
        PermissionName::CreateAllianceCompany,
        PermissionName::UpdateAllianceCompany,
        PermissionName::DeleteAllianceCompany,
        PermissionName::RestoreAllianceCompany,
        PermissionName::BulkDeleteAllianceCompany,
        PermissionName::BulkRestoreAllianceCompany,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function allianceCompanyActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? allianceCompanyPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function allianceCompanyNames(string $query = ''): array
{
    $names = [];

    test()->get('/alliance-companies'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('AllianceCompanies/Index', false);
            $names = array_column($page->toArray()['props']['allianceCompanies']['data'], 'alliance_company_name');
        });

    return $names;
}

dataset('allianceCompany routes', [
    'index' => ['GET', '/alliance-companies', PermissionName::ViewAnyAllianceCompany],
    'create' => ['GET', '/alliance-companies/create', PermissionName::CreateAllianceCompany],
    'store' => ['POST', '/alliance-companies', PermissionName::CreateAllianceCompany],
    'bulk delete' => ['POST', '/alliance-companies/bulk-delete', PermissionName::BulkDeleteAllianceCompany],
    'bulk restore' => ['POST', '/alliance-companies/bulk-restore', PermissionName::BulkRestoreAllianceCompany],
    'show' => ['GET', '/alliance-companies/{uuid}', PermissionName::ViewAllianceCompany],
    'edit' => ['GET', '/alliance-companies/{uuid}/edit', PermissionName::UpdateAllianceCompany],
    'update' => ['PUT', '/alliance-companies/{uuid}', PermissionName::UpdateAllianceCompany],
    'destroy' => ['DELETE', '/alliance-companies/{uuid}', PermissionName::DeleteAllianceCompany],
    'restore' => ['PATCH', '/alliance-companies/{uuid}/restore', PermissionName::RestoreAllianceCompany],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', AllianceCompany::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('allianceCompany routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        allianceCompanyPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = AllianceCompany::factory()->create();

    $this->actingAs(allianceCompanyActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(AllianceCompany::query()->count())->toBe(1);
})->with('allianceCompany routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(allianceCompanyActor());

    $this->get('/alliance-companies/1')->assertNotFound();
    $this->get('/alliance-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/alliance-companies/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/alliance-companies/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/alliance-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/alliance-companies/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = allianceCompanyActor();

    $response = $this->actingAs($actor)->post('/alliance-companies', [
        'alliance_company_name' => '  Qxalpha    Record ',
        'phone' => '(888) 735-4611',
        'email' => 'Info@Example.COM',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'user_id' => User::factory()->create()->id,
    ]);

    $record = AllianceCompany::query()->sole();

    $response->assertRedirect("/alliance-companies/{$record->uuid}");
    expect($record->alliance_company_name)->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000')
        ->and($record->phone)->toBe('+18887354611')
        ->and($record->email)->toBe('info@example.com')
        ->and($record->user_id)->toBe($actor->id);
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(allianceCompanyActor())
        ->postJson('/alliance-companies', ['alliance_company_name' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(AllianceCompany::query()->count())->toBe(0);
})->with([
    'missing name' => [['alliance_company_name' => ''], 'alliance_company_name'],
    'name too long' => [['alliance_company_name' => str_repeat('a', 256)], 'alliance_company_name'],
    'bad address' => [['address' => str_repeat('a', 256)], 'address'],
    'bad phone' => [['phone' => '12345'], 'phone'],
    'bad email' => [['email' => 'consultar@'], 'email'],
    'bad website' => [['website' => 'javascript:alert(1)'], 'website'],
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(allianceCompanyActor());
    $record = AllianceCompany::factory()->create(['alliance_company_name' => 'Qxalpha Record']);

    $this->postJson('/alliance-companies', ['alliance_company_name' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('alliance_company_name');

    $record->delete();

    $this->postJson('/alliance-companies', ['alliance_company_name' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('alliance_company_name');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(allianceCompanyActor());
    $record = AllianceCompany::factory()->create(['alliance_company_name' => 'Qxalpha']);

    $this->put("/alliance-companies/{$record->uuid}", [
        'alliance_company_name' => 'Qxalpha',
        'address' => 'Updated value',
    ])->assertRedirect("/alliance-companies/{$record->uuid}");

    expect($record->fresh()->getRawOriginal('address'))->toBe('Updated value')
        ->and($record->fresh()->alliance_company_name)->toBe('Qxalpha');

    $this->putJson("/alliance-companies/{$record->uuid}", ['alliance_company_name' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('alliance_company_name');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = allianceCompanyActor();
    $this->actingAs($actor);
    $record = AllianceCompany::factory()->create();

    $this->delete("/alliance-companies/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/alliance-companies/{$record->uuid}")->assertNotFound();

    $this->patch("/alliance-companies/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/alliance-companies/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(allianceCompanyActor());
    $records = AllianceCompany::factory()->count(3)->create();

    $this->post('/alliance-companies/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 alliance companies deleted.');
    expect(AllianceCompany::query()->count())->toBe(1);

    $this->post('/alliance-companies/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 alliance companies restored.');
    expect(AllianceCompany::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(allianceCompanyActor());
    $uuid = AllianceCompany::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/alliance-companies/bulk-delete', '/alliance-companies/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(allianceCompanyActor());
    AllianceCompany::factory()->create(['alliance_company_name' => 'Qxalpha']);
    AllianceCompany::factory()->create(['alliance_company_name' => 'Qxzulu']);
    AllianceCompany::factory()->create(['alliance_company_name' => 'Qxgone'])->delete();

    expect(allianceCompanyNames())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(allianceCompanyNames('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(allianceCompanyNames('?search=%25'))->toBe([])
        ->and(allianceCompanyNames('?sort=-alliance_company_name'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(allianceCompanyNames('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(allianceCompanyNames('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(allianceCompanyActor())
        ->getJson('/alliance-companies?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(allianceCompanyActor());
    $record = AllianceCompany::factory()->create();

    expect(array_keys(AllianceCompanyData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(allianceCompanyActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/alliance-companies')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    AllianceCompany::factory()->create(['user_id' => User::factory()]);
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    AllianceCompany::factory()->count(10)->create(['user_id' => User::factory()]);

    expect($count())->toBe($single);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(AllianceCompanySeeder::class);
    $records = AllianceCompany::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            AllianceCompanyValidation::normalize(AllianceCompanyData::fromModel($record)->toArray()),
            AllianceCompanyValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->alliance_company_name);
    }
});
