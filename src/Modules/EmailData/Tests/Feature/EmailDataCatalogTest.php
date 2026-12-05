<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\EmailDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\EmailData\Data\EmailDataData;
use Modules\EmailData\Models\EmailData;
use Modules\EmailData\Support\EmailDataValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function emailDataPermissions(): array
{
    return [
        PermissionName::ViewAnyEmailData,
        PermissionName::ViewEmailData,
        PermissionName::CreateEmailData,
        PermissionName::UpdateEmailData,
        PermissionName::DeleteEmailData,
        PermissionName::RestoreEmailData,
        PermissionName::BulkDeleteEmailData,
        PermissionName::BulkRestoreEmailData,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function emailDataActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? emailDataPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function emailDataNames(string $query = ''): array
{
    $names = [];

    test()->get('/email-data'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('EmailData/Index', false);
            $names = array_column($page->toArray()['props']['emailRecords']['data'], 'email');
        });

    return $names;
}

dataset('emailData routes', [
    'index' => ['GET', '/email-data', PermissionName::ViewAnyEmailData],
    'create' => ['GET', '/email-data/create', PermissionName::CreateEmailData],
    'store' => ['POST', '/email-data', PermissionName::CreateEmailData],
    'bulk delete' => ['POST', '/email-data/bulk-delete', PermissionName::BulkDeleteEmailData],
    'bulk restore' => ['POST', '/email-data/bulk-restore', PermissionName::BulkRestoreEmailData],
    'show' => ['GET', '/email-data/{uuid}', PermissionName::ViewEmailData],
    'edit' => ['GET', '/email-data/{uuid}/edit', PermissionName::UpdateEmailData],
    'update' => ['PUT', '/email-data/{uuid}', PermissionName::UpdateEmailData],
    'destroy' => ['DELETE', '/email-data/{uuid}', PermissionName::DeleteEmailData],
    'restore' => ['PATCH', '/email-data/{uuid}/restore', PermissionName::RestoreEmailData],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', EmailData::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('emailData routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        emailDataPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = EmailData::factory()->create();

    $this->actingAs(emailDataActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(EmailData::query()->count())->toBe(1);
})->with('emailData routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(emailDataActor());

    $this->get('/email-data/1')->assertNotFound();
    $this->get('/email-data/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/email-data/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/email-data/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/email-data/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/email-data/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a lower-cased address and ignores server-owned fields', function (): void {
    $actor = emailDataActor();

    $response = $this->actingAs($actor)->post('/email-data', [
        'email' => '  Info@Example.COM ',
        'phone' => '(888) 735-4611',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'user_id' => User::factory()->create()->id,
    ]);

    $record = EmailData::query()->sole();

    $response->assertRedirect("/email-data/{$record->uuid}");
    expect($record->email)->toBe('info@example.com')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000')
        ->and($record->phone)->toBe('+18887354611')
        ->and($record->type)->toBeNull()
        ->and($record->user_id)->toBe($actor->id);
});

it('lets records share a phone and a type', function (): void {
    $this->actingAs(emailDataActor());
    EmailData::factory()->create(['phone' => '+18887354611', 'type' => 'Info']);

    $this->post('/email-data', ['email' => 'second@example.com', 'phone' => '+18887354611', 'type' => 'Info'])
        ->assertSessionHasNoErrors();

    expect(EmailData::query()->count())->toBe(2);
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(emailDataActor())
        ->postJson('/email-data', ['email' => 'qxalpha@example.com', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(EmailData::query()->count())->toBe(0);
})->with([
    'missing email' => [['email' => ''], 'email'],
    'email too long' => [['email' => str_repeat('a', 250).'@example.com'], 'email'],
    'no domain' => [['email' => 'consultar@'], 'email'],
    'two addresses' => [['email' => 'a@example.com, b@example.com'], 'email'],
    'inner space' => [['email' => 'a b@example.com'], 'email'],
    'bad phone' => [['phone' => '12345'], 'phone'],
    'bad type' => [['type' => str_repeat('a', 51)], 'type'],
    'bad description' => [['description' => str_repeat('a', 2001)], 'description'],
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(emailDataActor());
    $record = EmailData::factory()->create(['email' => 'qxalpha@example.com']);

    $this->postJson('/email-data', ['email' => 'QXALPHA@Example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');

    $record->delete();

    $this->postJson('/email-data', ['email' => 'qxalpha@example.com'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(emailDataActor());
    $record = EmailData::factory()->create(['email' => 'qxalpha@example.com']);

    $this->put("/email-data/{$record->uuid}", [
        'email' => 'qxalpha@example.com',
        'phone' => '+18885550100',
    ])->assertRedirect("/email-data/{$record->uuid}");

    expect($record->fresh()->getRawOriginal('phone'))->toBe('+18885550100')
        ->and($record->fresh()->email)->toBe('qxalpha@example.com');

    $this->putJson("/email-data/{$record->uuid}", ['email' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = emailDataActor();
    $this->actingAs($actor);
    $record = EmailData::factory()->create();

    $this->delete("/email-data/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/email-data/{$record->uuid}")->assertNotFound();

    $this->patch("/email-data/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/email-data/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(emailDataActor());
    $records = EmailData::factory()->count(3)->create();

    $this->post('/email-data/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 email records deleted.');
    expect(EmailData::query()->count())->toBe(1);

    $this->post('/email-data/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 email records restored.');
    expect(EmailData::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(emailDataActor());
    $uuid = EmailData::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/email-data/bulk-delete', '/email-data/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(emailDataActor());
    EmailData::factory()->create(['email' => 'qxalpha@example.com']);
    EmailData::factory()->create(['email' => 'qxzulu@example.com']);
    EmailData::factory()->create(['email' => 'qxgone@example.com'])->delete();

    expect(emailDataNames())->toBe(['qxalpha@example.com', 'qxzulu@example.com'])
        ->and(emailDataNames('?search=qxzu'))->toBe(['qxzulu@example.com'])
        ->and(emailDataNames('?search=%25'))->toBe([])
        ->and(emailDataNames('?sort=-email'))->toBe(['qxzulu@example.com', 'qxalpha@example.com'])
        ->and(emailDataNames('?per_page=1&page=2'))->toBe(['qxzulu@example.com'])
        ->and(emailDataNames('?filter%5Btrashed%5D=1'))->toBe(['qxgone@example.com']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(emailDataActor())
        ->getJson('/email-data?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(emailDataActor());
    $record = EmailData::factory()->create();

    expect(array_keys(EmailDataData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(emailDataActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/email-data')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    EmailData::factory()->create(['user_id' => User::factory()]);
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    EmailData::factory()->count(10)->create(['user_id' => User::factory()]);

    expect($count())->toBe($single);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(EmailDataSeeder::class);
    $records = EmailData::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            EmailDataValidation::normalize(EmailDataData::fromModel($record)->toArray()),
            EmailDataValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->email);
    }
});
