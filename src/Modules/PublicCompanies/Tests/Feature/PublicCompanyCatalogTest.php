<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\PublicCompanySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\PublicCompanies\Data\PublicCompanyData;
use Modules\PublicCompanies\Models\PublicCompany;
use Modules\PublicCompanies\Support\PublicCompanyValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function publicCompanyPermissions(): array
{
    return [
        PermissionName::ViewAnyPublicCompany,
        PermissionName::ViewPublicCompany,
        PermissionName::CreatePublicCompany,
        PermissionName::UpdatePublicCompany,
        PermissionName::DeletePublicCompany,
        PermissionName::RestorePublicCompany,
        PermissionName::BulkDeletePublicCompany,
        PermissionName::BulkRestorePublicCompany,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function publicCompanyActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? publicCompanyPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function publicCompanyNames(string $query = ''): array
{
    $names = [];

    test()->get('/public-companies'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('PublicCompanies/Index', false);
            $names = array_column($page->toArray()['props']['publicCompanies']['data'], 'public_company_name');
        });

    return $names;
}

dataset('publicCompany routes', [
    'index' => ['GET', '/public-companies', PermissionName::ViewAnyPublicCompany],
    'create' => ['GET', '/public-companies/create', PermissionName::CreatePublicCompany],
    'store' => ['POST', '/public-companies', PermissionName::CreatePublicCompany],
    'bulk delete' => ['POST', '/public-companies/bulk-delete', PermissionName::BulkDeletePublicCompany],
    'bulk restore' => ['POST', '/public-companies/bulk-restore', PermissionName::BulkRestorePublicCompany],
    'show' => ['GET', '/public-companies/{uuid}', PermissionName::ViewPublicCompany],
    'edit' => ['GET', '/public-companies/{uuid}/edit', PermissionName::UpdatePublicCompany],
    'update' => ['PUT', '/public-companies/{uuid}', PermissionName::UpdatePublicCompany],
    'destroy' => ['DELETE', '/public-companies/{uuid}', PermissionName::DeletePublicCompany],
    'restore' => ['PATCH', '/public-companies/{uuid}/restore', PermissionName::RestorePublicCompany],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', PublicCompany::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('publicCompany routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        publicCompanyPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = PublicCompany::factory()->create();

    $this->actingAs(publicCompanyActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(PublicCompany::query()->count())->toBe(1);
})->with('publicCompany routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(publicCompanyActor());

    $this->get('/public-companies/1')->assertNotFound();
    $this->get('/public-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/public-companies/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/public-companies/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/public-companies/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/public-companies/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = publicCompanyActor();

    $response = $this->actingAs($actor)->post('/public-companies', [
        'public_company_name' => '  Qxalpha    Record ',
        'phone' => '(888) 735-4611',
        'email' => 'Info@Example.COM',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'user_id' => User::factory()->create()->id,
    ]);

    $record = PublicCompany::query()->sole();

    $response->assertRedirect("/public-companies/{$record->uuid}");
    expect($record->public_company_name)->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000')
        ->and($record->phone)->toBe('+18887354611')
        ->and($record->email)->toBe('info@example.com')
        ->and($record->user_id)->toBe($actor->id);
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(publicCompanyActor())
        ->postJson('/public-companies', ['public_company_name' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(PublicCompany::query()->count())->toBe(0);
})->with([
    'missing name' => [['public_company_name' => ''], 'public_company_name'],
    'name too long' => [['public_company_name' => str_repeat('a', 256)], 'public_company_name'],
    'bad unit' => [['unit' => str_repeat('a', 256)], 'unit'],
    'bad address' => [['address' => str_repeat('a', 1001)], 'address'],
    'bad phone' => [['phone' => '12345'], 'phone'],
    'bad email' => [['email' => 'consultar@'], 'email'],
    'bad website' => [['website' => 'javascript:alert(1)'], 'website'],
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(publicCompanyActor());
    $record = PublicCompany::factory()->create(['public_company_name' => 'Qxalpha Record']);

    $this->postJson('/public-companies', ['public_company_name' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('public_company_name');

    $record->delete();

    $this->postJson('/public-companies', ['public_company_name' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('public_company_name');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(publicCompanyActor());
    $record = PublicCompany::factory()->create(['public_company_name' => 'Qxalpha']);

    $this->put("/public-companies/{$record->uuid}", [
        'public_company_name' => 'Qxalpha',
        'unit' => 'Updated value',
    ])->assertRedirect("/public-companies/{$record->uuid}");

    expect($record->fresh()->getRawOriginal('unit'))->toBe('Updated value')
        ->and($record->fresh()->public_company_name)->toBe('Qxalpha');

    $this->putJson("/public-companies/{$record->uuid}", ['public_company_name' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('public_company_name');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = publicCompanyActor();
    $this->actingAs($actor);
    $record = PublicCompany::factory()->create();

    $this->delete("/public-companies/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/public-companies/{$record->uuid}")->assertNotFound();

    $this->patch("/public-companies/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/public-companies/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(publicCompanyActor());
    $records = PublicCompany::factory()->count(3)->create();

    $this->post('/public-companies/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 public companies deleted.');
    expect(PublicCompany::query()->count())->toBe(1);

    $this->post('/public-companies/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 public companies restored.');
    expect(PublicCompany::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(publicCompanyActor());
    $uuid = PublicCompany::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/public-companies/bulk-delete', '/public-companies/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(publicCompanyActor());
    PublicCompany::factory()->create(['public_company_name' => 'Qxalpha']);
    PublicCompany::factory()->create(['public_company_name' => 'Qxzulu']);
    PublicCompany::factory()->create(['public_company_name' => 'Qxgone'])->delete();

    expect(publicCompanyNames())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(publicCompanyNames('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(publicCompanyNames('?search=%25'))->toBe([])
        ->and(publicCompanyNames('?sort=-public_company_name'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(publicCompanyNames('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(publicCompanyNames('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(publicCompanyActor())
        ->getJson('/public-companies?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(publicCompanyActor());
    $record = PublicCompany::factory()->create();

    expect(array_keys(PublicCompanyData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(publicCompanyActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/public-companies')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    PublicCompany::factory()->create(['user_id' => User::factory()]);
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    PublicCompany::factory()->count(10)->create(['user_id' => User::factory()]);

    expect($count())->toBe($single);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(PublicCompanySeeder::class);
    $records = PublicCompany::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            PublicCompanyValidation::normalize(PublicCompanyData::fromModel($record)->toArray()),
            PublicCompanyValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->public_company_name);
    }
});
