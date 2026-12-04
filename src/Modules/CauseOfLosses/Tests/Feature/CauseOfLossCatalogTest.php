<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\CauseOfLossSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\CauseOfLosses\Data\CauseOfLossData;
use Modules\CauseOfLosses\Models\CauseOfLoss;
use Modules\CauseOfLosses\Support\CauseOfLossValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function causeOfLossPermissions(): array
{
    return [
        PermissionName::ViewAnyCauseOfLoss,
        PermissionName::ViewCauseOfLoss,
        PermissionName::CreateCauseOfLoss,
        PermissionName::UpdateCauseOfLoss,
        PermissionName::DeleteCauseOfLoss,
        PermissionName::RestoreCauseOfLoss,
        PermissionName::BulkDeleteCauseOfLoss,
        PermissionName::BulkRestoreCauseOfLoss,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function causeOfLossActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? causeOfLossPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function causeOfLossNames(string $query = ''): array
{
    $names = [];

    test()->get('/cause-of-losses'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('CauseOfLosses/Index', false);
            $names = array_column($page->toArray()['props']['causeOfLosses']['data'], 'cause_loss_name');
        });

    return $names;
}

dataset('causeOfLoss routes', [
    'index' => ['GET', '/cause-of-losses', PermissionName::ViewAnyCauseOfLoss],
    'create' => ['GET', '/cause-of-losses/create', PermissionName::CreateCauseOfLoss],
    'store' => ['POST', '/cause-of-losses', PermissionName::CreateCauseOfLoss],
    'bulk delete' => ['POST', '/cause-of-losses/bulk-delete', PermissionName::BulkDeleteCauseOfLoss],
    'bulk restore' => ['POST', '/cause-of-losses/bulk-restore', PermissionName::BulkRestoreCauseOfLoss],
    'show' => ['GET', '/cause-of-losses/{uuid}', PermissionName::ViewCauseOfLoss],
    'edit' => ['GET', '/cause-of-losses/{uuid}/edit', PermissionName::UpdateCauseOfLoss],
    'update' => ['PUT', '/cause-of-losses/{uuid}', PermissionName::UpdateCauseOfLoss],
    'destroy' => ['DELETE', '/cause-of-losses/{uuid}', PermissionName::DeleteCauseOfLoss],
    'restore' => ['PATCH', '/cause-of-losses/{uuid}/restore', PermissionName::RestoreCauseOfLoss],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', CauseOfLoss::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('causeOfLoss routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        causeOfLossPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = CauseOfLoss::factory()->create();

    $this->actingAs(causeOfLossActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(CauseOfLoss::query()->count())->toBe(1);
})->with('causeOfLoss routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(causeOfLossActor());

    $this->get('/cause-of-losses/1')->assertNotFound();
    $this->get('/cause-of-losses/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/cause-of-losses/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/cause-of-losses/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/cause-of-losses/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/cause-of-losses/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = causeOfLossActor();

    $response = $this->actingAs($actor)->post('/cause-of-losses', [
        'cause_loss_name' => '  Qxalpha    Record ',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
    ]);

    $record = CauseOfLoss::query()->sole();

    $response->assertRedirect("/cause-of-losses/{$record->uuid}");
    expect($record->cause_loss_name)->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000');
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(causeOfLossActor())
        ->postJson('/cause-of-losses', ['cause_loss_name' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(CauseOfLoss::query()->count())->toBe(0);
})->with([
    'missing name' => [['cause_loss_name' => ''], 'cause_loss_name'],
    'name too long' => [['cause_loss_name' => str_repeat('a', 256)], 'cause_loss_name'],
    'bad description' => [['description' => str_repeat('a', 2001)], 'description'],
    'bad severity' => [['severity' => 'extreme'], 'severity'],
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(causeOfLossActor());
    $record = CauseOfLoss::factory()->create(['cause_loss_name' => 'Qxalpha Record']);

    $this->postJson('/cause-of-losses', ['cause_loss_name' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cause_loss_name');

    $record->delete();

    $this->postJson('/cause-of-losses', ['cause_loss_name' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cause_loss_name');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(causeOfLossActor());
    $record = CauseOfLoss::factory()->create(['cause_loss_name' => 'Qxalpha']);

    $this->put("/cause-of-losses/{$record->uuid}", [
        'cause_loss_name' => 'Qxalpha',
        'description' => 'Updated value',
    ])->assertRedirect("/cause-of-losses/{$record->uuid}");

    expect($record->fresh()->getRawOriginal('description'))->toBe('Updated value')
        ->and($record->fresh()->cause_loss_name)->toBe('Qxalpha');

    $this->putJson("/cause-of-losses/{$record->uuid}", ['cause_loss_name' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cause_loss_name');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = causeOfLossActor();
    $this->actingAs($actor);
    $record = CauseOfLoss::factory()->create();

    $this->delete("/cause-of-losses/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/cause-of-losses/{$record->uuid}")->assertNotFound();

    $this->patch("/cause-of-losses/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/cause-of-losses/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(causeOfLossActor());
    $records = CauseOfLoss::factory()->count(3)->create();

    $this->post('/cause-of-losses/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 causes of loss deleted.');
    expect(CauseOfLoss::query()->count())->toBe(1);

    $this->post('/cause-of-losses/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 causes of loss restored.');
    expect(CauseOfLoss::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(causeOfLossActor());
    $uuid = CauseOfLoss::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/cause-of-losses/bulk-delete', '/cause-of-losses/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(causeOfLossActor());
    CauseOfLoss::factory()->create(['cause_loss_name' => 'Qxalpha']);
    CauseOfLoss::factory()->create(['cause_loss_name' => 'Qxzulu']);
    CauseOfLoss::factory()->create(['cause_loss_name' => 'Qxgone'])->delete();

    expect(causeOfLossNames())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(causeOfLossNames('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(causeOfLossNames('?search=%25'))->toBe([])
        ->and(causeOfLossNames('?sort=-cause_loss_name'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(causeOfLossNames('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(causeOfLossNames('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(causeOfLossActor())
        ->getJson('/cause-of-losses?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(causeOfLossActor());
    $record = CauseOfLoss::factory()->create();

    expect(array_keys(CauseOfLossData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(causeOfLossActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/cause-of-losses')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    CauseOfLoss::factory()->create();
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    CauseOfLoss::factory()->count(10)->create();

    expect($count())->toBe($single);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(CauseOfLossSeeder::class);
    $records = CauseOfLoss::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            CauseOfLossValidation::normalize(CauseOfLossData::fromModel($record)->toArray()),
            CauseOfLossValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->cause_loss_name);
    }
});
