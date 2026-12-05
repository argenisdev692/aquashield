<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\ClaimStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\ClaimStatuses\Data\ClaimStatusData;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Modules\ClaimStatuses\Support\ClaimStatusValidation;
use Shared\Domain\Enums\Permission as PermissionName;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function claimStatusPermissions(): array
{
    return [
        PermissionName::ViewAnyClaimStatus,
        PermissionName::ViewClaimStatus,
        PermissionName::CreateClaimStatus,
        PermissionName::UpdateClaimStatus,
        PermissionName::DeleteClaimStatus,
        PermissionName::RestoreClaimStatus,
        PermissionName::BulkDeleteClaimStatus,
        PermissionName::BulkRestoreClaimStatus,
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function claimStatusActor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? claimStatusPermissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function claimStatusNames(string $query = ''): array
{
    $names = [];

    test()->get('/claim-statuses'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('ClaimStatuses/Index', false);
            $names = array_column($page->toArray()['props']['claimStatuses']['data'], 'claim_status_name');
        });

    return $names;
}

dataset('claimStatus routes', [
    'index' => ['GET', '/claim-statuses', PermissionName::ViewAnyClaimStatus],
    'create' => ['GET', '/claim-statuses/create', PermissionName::CreateClaimStatus],
    'store' => ['POST', '/claim-statuses', PermissionName::CreateClaimStatus],
    'bulk delete' => ['POST', '/claim-statuses/bulk-delete', PermissionName::BulkDeleteClaimStatus],
    'bulk restore' => ['POST', '/claim-statuses/bulk-restore', PermissionName::BulkRestoreClaimStatus],
    'show' => ['GET', '/claim-statuses/{uuid}', PermissionName::ViewClaimStatus],
    'edit' => ['GET', '/claim-statuses/{uuid}/edit', PermissionName::UpdateClaimStatus],
    'update' => ['PUT', '/claim-statuses/{uuid}', PermissionName::UpdateClaimStatus],
    'destroy' => ['DELETE', '/claim-statuses/{uuid}', PermissionName::DeleteClaimStatus],
    'restore' => ['PATCH', '/claim-statuses/{uuid}/restore', PermissionName::RestoreClaimStatus],
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', ClaimStatus::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('claimStatus routes');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        claimStatusPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = ClaimStatus::factory()->create();

    $this->actingAs(claimStatusActor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(ClaimStatus::query()->count())->toBe(1);
})->with('claimStatus routes');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(claimStatusActor());

    $this->get('/claim-statuses/1')->assertNotFound();
    $this->get('/claim-statuses/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->get('/claim-statuses/0198f000-0000-7000-8000-000000000000/edit')->assertNotFound();
    $this->put('/claim-statuses/0198f000-0000-7000-8000-000000000000', [])->assertNotFound();
    $this->delete('/claim-statuses/0198f000-0000-7000-8000-000000000000')->assertNotFound();
    $this->patch('/claim-statuses/0198f000-0000-7000-8000-000000000000/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = claimStatusActor();

    $response = $this->actingAs($actor)->post('/claim-statuses', [
        'claim_status_name' => '  Qxalpha    Record ',
        'uuid' => '0198f000-0000-7000-8000-000000000000',
    ]);

    $record = ClaimStatus::query()->sole();

    $response->assertRedirect("/claim-statuses/{$record->uuid}");
    expect($record->claim_status_name)->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('0198f000-0000-7000-8000-000000000000');
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(claimStatusActor())
        ->postJson('/claim-statuses', ['claim_status_name' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(ClaimStatus::query()->count())->toBe(0);
})->with([
    'missing name' => [['claim_status_name' => ''], 'claim_status_name'],
    'name too long' => [['claim_status_name' => str_repeat('a', 256)], 'claim_status_name'],
    'colour name' => [['background_color' => 'red'], 'background_color'],
    'colour without hash' => [['background_color' => '2563EB'], 'background_color'],
    'short colour' => [['background_color' => '#FFF'], 'background_color'],
    'colour with alpha' => [['background_color' => '#2563EBFF'], 'background_color'],
    'non-hex digits' => [['background_color' => '#GGGGGG'], 'background_color'],
    'css function' => [['background_color' => 'url(x)'], 'background_color'],
    'colour as array' => [['background_color' => ['#2563EB']], 'background_color'],
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(claimStatusActor());
    $record = ClaimStatus::factory()->create(['claim_status_name' => 'Qxalpha Record']);

    $this->postJson('/claim-statuses', ['claim_status_name' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('claim_status_name');

    $record->delete();

    $this->postJson('/claim-statuses', ['claim_status_name' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('claim_status_name');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(claimStatusActor());
    $record = ClaimStatus::factory()->create(['claim_status_name' => 'Qxalpha']);

    $this->put("/claim-statuses/{$record->uuid}", [
        'claim_status_name' => 'Qxalpha',
        'background_color' => '#2563eb',
    ])->assertRedirect("/claim-statuses/{$record->uuid}");

    expect($record->fresh()->getRawOriginal('background_color'))->toBe('#2563EB')
        ->and($record->fresh()->claim_status_name)->toBe('Qxalpha');

    $this->putJson("/claim-statuses/{$record->uuid}", ['claim_status_name' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('claim_status_name');
});

it('keeps the colour when it is not submitted and clears it when sent empty', function (): void {
    $this->actingAs(claimStatusActor());
    $record = ClaimStatus::factory()->create(['background_color' => '#067A5B']);

    $this->put("/claim-statuses/{$record->uuid}", ['claim_status_name' => 'Qxalpha'])->assertRedirect();
    expect($record->fresh()->background_color)->toBe('#067A5B');

    $this->put("/claim-statuses/{$record->uuid}", ['background_color' => ''])->assertRedirect();
    expect($record->fresh()->background_color)->toBeNull();
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = claimStatusActor();
    $this->actingAs($actor);
    $record = ClaimStatus::factory()->create();

    $this->delete("/claim-statuses/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/claim-statuses/{$record->uuid}")->assertNotFound();

    $this->patch("/claim-statuses/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/claim-statuses/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(claimStatusActor());
    $records = ClaimStatus::factory()->count(3)->create();

    $this->post('/claim-statuses/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 claim statuses deleted.');
    expect(ClaimStatus::query()->count())->toBe(1);

    $this->post('/claim-statuses/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 claim statuses restored.');
    expect(ClaimStatus::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(claimStatusActor());
    $uuid = ClaimStatus::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/claim-statuses/bulk-delete', '/claim-statuses/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(claimStatusActor());
    ClaimStatus::factory()->create(['claim_status_name' => 'Qxalpha']);
    ClaimStatus::factory()->create(['claim_status_name' => 'Qxzulu']);
    ClaimStatus::factory()->create(['claim_status_name' => 'Qxgone'])->delete();

    expect(claimStatusNames())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(claimStatusNames('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(claimStatusNames('?search=%25'))->toBe([])
        ->and(claimStatusNames('?sort=-claim_status_name'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(claimStatusNames('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(claimStatusNames('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(claimStatusActor())
        ->getJson('/claim-statuses?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(claimStatusActor());
    $record = ClaimStatus::factory()->create();

    expect(array_keys(ClaimStatusData::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(claimStatusActor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/claim-statuses')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    ClaimStatus::factory()->create();
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    ClaimStatus::factory()->count(10)->create();

    expect($count())->toBe($single);
});

it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(ClaimStatusSeeder::class);
    $records = ClaimStatus::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            ClaimStatusValidation::normalize(ClaimStatusData::fromModel($record)->toArray()),
            ClaimStatusValidation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->claim_status_name);
    }
});
