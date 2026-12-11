<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\EsxFiles\Tests\Support\EsxFixtures;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2_private');
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    $this->michael = EsxFixtures::user('PUBLIC_ADJUSTER');
    $this->rafael = EsxFixtures::user('PUBLIC_ADJUSTER');
    $this->admin = EsxFixtures::user('ADMIN');
    $this->file = EsxFixtures::file($this->admin, 'Office estimate');
    $this->url = "/api/esx-files/{$this->file->uuid}/assignments";
});

it('shares a file with several public adjusters, remembering who granted it', function (): void {
    $this->actingAs($this->admin)
        ->putJson($this->url, ['public_adjuster_uuids' => [$this->michael->uuid, $this->rafael->uuid]])
        ->assertOk()
        ->assertJsonCount(2, 'data.assignees');

    expect(DB::table('file_assignment_esxes')->where('file_id', $this->file->id)->pluck('assigned_by')->unique()->all())
        ->toBe([$this->admin->id]);

    $this->actingAs($this->michael)->getJson("/api/esx-files/{$this->file->uuid}/download")->assertOk();
    $this->actingAs($this->rafael)->getJson('/api/esx-files')->assertJsonPath('total', 1);
});

it('changes only what differs and keeps the original grantor', function (): void {
    $second = EsxFixtures::user('ADMIN');
    EsxFixtures::share($this->file, $this->michael, $this->admin);

    $this->actingAs($second)
        ->putJson($this->url, ['public_adjuster_uuids' => [$this->michael->uuid, $this->rafael->uuid]])
        ->assertOk();

    $grantors = DB::table('file_assignment_esxes')->pluck('assigned_by', 'public_adjuster_id');

    expect($grantors[$this->michael->id])->toBe($this->admin->id)
        ->and($grantors[$this->rafael->id])->toBe($second->id);

    $entry = Activity::query()->where('event', 'esx_file.assignments_changed')->sole();

    expect($entry->properties->all())->toMatchArray(['added' => [$this->rafael->uuid], 'removed' => []]);
});

it('unshares with an empty list and revokes access at once', function (): void {
    EsxFixtures::share($this->file, $this->michael, $this->admin);
    $this->actingAs($this->admin)->putJson($this->url, ['public_adjuster_uuids' => []])->assertOk()->assertJsonPath('data.assignees', []);

    $this->actingAs($this->michael)->getJson("/api/esx-files/{$this->file->uuid}")->assertForbidden();
});

it('writes no audit entry when nothing changed', function (): void {
    EsxFixtures::share($this->file, $this->michael, $this->admin);

    $this->actingAs($this->admin)->putJson($this->url, ['public_adjuster_uuids' => [$this->michael->uuid]])->assertOk();

    expect(Activity::query()->where('event', 'esx_file.assignments_changed')->count())->toBe(0);
});

it('only assigns to an active public adjuster', function (): void {
    $notAdjuster = EsxFixtures::user('ADMIN');
    $gone = EsxFixtures::user('PUBLIC_ADJUSTER');
    $gone->delete();
    $this->actingAs($this->admin);

    foreach ([$notAdjuster->uuid, $gone->uuid, (string) fake()->uuid()] as $uuid) {
        $this->putJson($this->url, ['public_adjuster_uuids' => [$uuid]])
            ->assertStatus(422)
            ->assertJsonValidationErrors('public_adjuster_uuids');
    }

    expect(DB::table('file_assignment_esxes')->count())->toBe(0);
});

it('keeps an adjuster who was deactivated after the assignment', function (): void {
    EsxFixtures::share($this->file, $this->michael, $this->admin);
    $this->michael->delete();

    $this->actingAs($this->admin)
        ->putJson($this->url, ['public_adjuster_uuids' => [$this->michael->uuid, $this->rafael->uuid]])
        ->assertOk()
        ->assertJsonCount(2, 'data.assignees');
});

it('validates the payload', function (): void {
    $this->actingAs($this->admin);

    $this->putJson($this->url, [])->assertStatus(422)->assertJsonValidationErrors('public_adjuster_uuids');
    $this->putJson($this->url, ['public_adjuster_uuids' => 'x'])->assertStatus(422);
    $this->putJson($this->url, ['public_adjuster_uuids' => ['nope']])->assertStatus(422)->assertJsonValidationErrors('public_adjuster_uuids.0');
    $this->putJson($this->url, ['public_adjuster_uuids' => [$this->michael->uuid, $this->michael->uuid]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('public_adjuster_uuids.0');
    $this->putJson($this->url, ['public_adjuster_uuids' => array_fill(0, 51, (string) fake()->uuid())])->assertStatus(422);
});

it('refuses anybody without the assign permission, even for their own file', function (): void {
    $own = EsxFixtures::file($this->michael);

    $this->actingAs($this->michael)
        ->putJson("/api/esx-files/{$own->uuid}/assignments", ['public_adjuster_uuids' => [$this->rafael->uuid]])
        ->assertForbidden();

    $this->actingAs(User::factory()->create())
        ->putJson($this->url, ['public_adjuster_uuids' => []])
        ->assertForbidden();
});

it('cannot assign a deleted file', function (): void {
    $this->file->delete();

    $this->actingAs($this->admin)->putJson($this->url, ['public_adjuster_uuids' => []])->assertNotFound();
});

it('lets a role holding ASSIGN but not MANAGE_ALL share only the files it owns', function (): void {
    $lead = EsxFixtures::user('PUBLIC_ADJUSTER');
    $lead->givePermissionTo('ASSIGN_ESX_FILE');
    $own = EsxFixtures::file($lead);
    $this->actingAs($lead);

    $this->putJson("/api/esx-files/{$own->uuid}/assignments", ['public_adjuster_uuids' => [$this->rafael->uuid]])->assertOk();
    $this->putJson($this->url, ['public_adjuster_uuids' => [$this->rafael->uuid]])->assertForbidden();
});

it('offers the adjuster list only to those who assign', function (): void {
    $this->actingAs($this->admin)->get('/esx-files')->assertInertia(fn ($page) => $page
        ->component('EsxFiles/Index', false)
        ->has('publicAdjusters', 2)
        ->where('canAssign', true));

    $this->actingAs($this->michael)->get('/esx-files')->assertInertia(fn ($page) => $page
        ->component('EsxFiles/Index', false)
        ->missing('publicAdjusters')
        ->where('canAssign', false)
        ->where('canCreate', true));
});

it('cascades the grants away with the file or the adjuster', function (): void {
    EsxFixtures::share($this->file, $this->michael, $this->admin);

    $this->file->forceDelete();

    expect(DB::table('file_assignment_esxes')->count())->toBe(0);
});

it('refuses a second grant of the same file to the same adjuster at the database', function (): void {
    EsxFixtures::share($this->file, $this->michael, $this->admin);

    expect(fn () => EsxFixtures::share($this->file, $this->michael, $this->admin))
        ->toThrow(UniqueConstraintViolationException::class);
});
