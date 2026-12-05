<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\ZoneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Zones\Data\ZoneData;
use Modules\Zones\Enums\ZoneType;
use Modules\Zones\Models\Zone;
use Modules\Zones\Support\ZoneValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function zonePermissions(): array
{
    return [
        PermissionName::ViewAnyZone,
        PermissionName::ViewZone,
        PermissionName::CreateZone,
        PermissionName::UpdateZone,
        PermissionName::DeleteZone,
        PermissionName::RestoreZone,
        PermissionName::BulkDeleteZone,
        PermissionName::BulkRestoreZone,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function zoneActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? zonePermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function zoneNames(string $query = ''): array
{
    $names = [];

    test()->get('/zones'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('Zones/Index', false);
            $names = array_column($page->toArray()['props']['zones']['data'], 'zone_name');
        });

    return $names;
}

dataset('zone routes', [
    'index' => ['GET', '/zones', PermissionName::ViewAnyZone],
    'create' => ['GET', '/zones/create', PermissionName::CreateZone],
    'store' => ['POST', '/zones', PermissionName::CreateZone],
    'bulk delete' => ['POST', '/zones/bulk-delete', PermissionName::BulkDeleteZone],
    'bulk restore' => ['POST', '/zones/bulk-restore', PermissionName::BulkRestoreZone],
    'show' => ['GET', '/zones/{uuid}', PermissionName::ViewZone],
    'edit' => ['GET', '/zones/{uuid}/edit', PermissionName::UpdateZone],
    'update' => ['PUT', '/zones/{uuid}', PermissionName::UpdateZone],
    'destroy' => ['DELETE', '/zones/{uuid}', PermissionName::DeleteZone],
    'restore' => ['PATCH', '/zones/{uuid}/restore', PermissionName::RestoreZone],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', Zone::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('zone routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        zonePermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = Zone::factory()->create();

    $this->actingAs(zoneActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(Zone::query()->count())->toBe(1);
})->with('zone routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(zoneActor());

    $this->get('/zones/1')->assertNotFound();
    $this->get('/zones/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/zones/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/zones/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/zones/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/zones/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = zoneActor();

    $response = $this->actingAs($actor)->post('/zones', [
        'zone_name' => '  Qxalpha    Record ',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
        'user_id' => User::factory()->create()->id,
    ]);

    $record = Zone::query()->sole();

    $response->assertRedirect("/zones/{$record->uuid}");
    expect($record->zone_name)->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000')
        ->and($record->user_id)->toBe($actor->id);
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(zoneActor())
        ->postJson('/zones', ['zone_name' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(Zone::query()->count())->toBe(0);
})->with([
    'missing name' => [['zone_name' => ''], 'zone_name'],
    'name too long' => [['zone_name' => str_repeat('a', 256)], 'zone_name'],
    'unknown zone_type' => [['zone_type' => 'basement'], 'zone_type'],
    'null zone_type' => [['zone_type' => null], 'zone_type'],
    'code too long' => [['code' => str_repeat('a', 21)], 'code'],
    'code with a space' => [['code' => 'AB CD'], 'code'],
    'code not a string' => [['code' => ['AB']], 'code'],
    'bad description' => [['description' => str_repeat('a', 2001)], 'description'],
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(zoneActor());
    $record = Zone::factory()->create(['zone_name' => 'Qxalpha Record']);

    $this->postJson('/zones', ['zone_name' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('zone_name');

    $record->delete();

    $this->postJson('/zones', ['zone_name' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('zone_name');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(zoneActor());
    $record = Zone::factory()->create(['zone_name' => 'Qxalpha', 'zone_type' => ZoneType::Interior, 'code' => 'QXAL']);

    $this->put("/zones/{$record->uuid}", [
        'zone_name' => 'Qxalpha',
        'zone_type' => 'roof',
    ])->assertRedirect("/zones/{$record->uuid}");

    expect($record->fresh()->zone_type)->toBe(ZoneType::Roof)
        ->and($record->fresh()->zone_name)->toBe('Qxalpha')
        ->and($record->fresh()->code)->toBe('QXAL');

    $this->putJson("/zones/{$record->uuid}", ['zone_name' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('zone_name');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = zoneActor();
    $this->actingAs($actor);
    $record = Zone::factory()->create();

    $this->delete("/zones/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/zones/{$record->uuid}")->assertNotFound();

    $this->patch("/zones/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/zones/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(zoneActor());
    $records = Zone::factory()->count(3)->create();

    $this->post('/zones/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 zones deleted.');
    expect(Zone::query()->count())->toBe(1);

    $this->post('/zones/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 zones restored.');
    expect(Zone::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(zoneActor());
    $uuid = Zone::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/zones/bulk-delete', '/zones/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(zoneActor());
    Zone::factory()->create(['zone_name' => 'Qxalpha']);
    Zone::factory()->create(['zone_name' => 'Qxzulu']);
    Zone::factory()->create(['zone_name' => 'Qxgone'])->delete();

    expect(zoneNames())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(zoneNames('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(zoneNames('?search=%25'))->toBe([])
        ->and(zoneNames('?sort=-zone_name'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(zoneNames('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(zoneNames('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(zoneActor())
        ->getJson('/zones?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(zoneActor());
    $record = Zone::factory()->create();

    expect(array_keys(ZoneData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(zoneActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/zones')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    Zone::factory()->create(['user_id' => User::factory()]);
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    Zone::factory()->count(10)->create(['user_id' => User::factory()]);

    expect($count())->toBe($single);
});

it('stores the code upper case, allows none and defaults the type to interior', function (): void {
    $this->actingAs(zoneActor());

    $this->post('/zones', ['zone_name' => 'Qxalpha', 'code' => ' qx-1 '])->assertSessionHasNoErrors();
    $this->post('/zones', ['zone_name' => 'Qxbeta'])->assertSessionHasNoErrors();
    $this->post('/zones', ['zone_name' => 'Qxgamma', 'code' => ''])->assertSessionHasNoErrors();

    $first = Zone::query()->where('zone_name', 'Qxalpha')->sole();

    expect($first->code)->toBe('QX-1')
        ->and($first->zone_type)->toBe(ZoneType::Interior)
        ->and(Zone::query()->whereNull('code')->count())->toBe(2);
});

it('keeps the code unique regardless of case, including deleted records', function (): void {
    $this->actingAs(zoneActor());
    $record = Zone::factory()->create(['code' => 'QXAL']);
    $other = Zone::factory()->create(['code' => 'QXBE']);

    $this->postJson('/zones', ['zone_name' => 'Qxnew', 'code' => 'qxal'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
    $this->putJson("/zones/{$other->uuid}", ['code' => 'qxal'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
    $this->put("/zones/{$record->uuid}", ['code' => 'qxal'])->assertSessionHasNoErrors();

    $record->delete();

    $this->postJson('/zones', ['zone_name' => 'Qxnew', 'code' => 'QXAL'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('code');
});

it('reports a write that loses the race on a unique index on the right field', function (
    array $duplicate,
    string $field,
): void {
    Zone::factory()->create(['zone_name' => 'Qxalpha', 'code' => 'QXAL']);
    $late = Zone::factory()->make($duplicate);

    // Saved without validation, as when the other request commits after the check.
    expect(fn () => $late->saveUnique([]))->toThrow(
        function (ValidationException $exception) use ($field): void {
            expect(array_keys($exception->errors()))->toBe([$field]);
        },
    );
})->with([
    'name' => [['zone_name' => 'Qxalpha'], 'zone_name'],
    'code' => [['code' => 'QXAL'], 'code'],
]);

it('audits an edit with the old and new values', function (): void {
    $this->actingAs(zoneActor());
    $record = Zone::factory()->create(['zone_type' => ZoneType::Interior]);

    $this->put("/zones/{$record->uuid}", ['zone_type' => 'exterior'])->assertSessionHasNoErrors();

    $entry = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('event', 'updated')
        ->sole();

    expect($entry->attribute_changes['attributes'])->toBe(['zone_type' => 'exterior'])
        ->and($entry->attribute_changes['old'])->toBe(['zone_type' => 'interior']);
});

it('filters the list by type, alone and with deleted records', function (): void {
    $this->actingAs(zoneActor());
    Zone::factory()->create(['zone_name' => 'Qxalpha', 'zone_type' => ZoneType::Roof]);
    Zone::factory()->create(['zone_name' => 'Qxbeta', 'zone_type' => ZoneType::Interior]);
    Zone::factory()->create(['zone_name' => 'Qxgone', 'zone_type' => ZoneType::Roof])->delete();

    expect(zoneNames('?filter%5Bzone_type%5D=roof'))->toBe(['Qxalpha'])
        ->and(zoneNames('?zone_type=interior'))->toBe(['Qxbeta'])
        ->and(zoneNames('?zone_type=roof&filter%5Btrashed%5D=1'))->toBe(['Qxgone']);

    $this->getJson('/zones?zone_type=basement')->assertUnprocessable()->assertJsonValidationErrors('zone_type');
});

it('does not seed a zone again after its name or code was edited', function (): void {
    $this->seed(ZoneSeeder::class);
    $total = Zone::query()->count();

    Zone::query()->where('code', 'BATH')->sole()->update(['code' => 'BTH']);
    Zone::query()->where('code', 'KTCH')->sole()->update(['zone_name' => 'Main Kitchen']);

    $this->seed(ZoneSeeder::class);

    expect(Zone::query()->count())->toBe($total);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(ZoneSeeder::class);
    $records = Zone::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            ZoneValidation::normalize(ZoneData::fromModel($record)->toArray()),
            ZoneValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->zone_name);
    }
});
