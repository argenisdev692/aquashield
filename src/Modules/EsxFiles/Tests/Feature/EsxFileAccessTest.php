<?php

declare(strict_types=1);

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\EsxFiles\Models\EsxFile;
use Modules\EsxFiles\Tests\Support\EsxFixtures;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

uses(RefreshDatabase::class);

/*
 * Who may do what with whose file, with the grants the seeder really gives.
 */
beforeEach(function (): void {
    Storage::fake('r2_private');
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    $this->michael = EsxFixtures::user('PUBLIC_ADJUSTER');
    $this->rafael = EsxFixtures::user('PUBLIC_ADJUSTER');
    $this->admin = EsxFixtures::user('ADMIN');

    $this->mine = EsxFixtures::file($this->michael, 'Michael estimate');
    $this->theirs = EsxFixtures::file($this->rafael, 'Rafael estimate');
    // Uploaded by the office, shared with Rafael and Michael.
    $this->shared = EsxFixtures::file($this->admin, 'Office estimate');
    EsxFixtures::share($this->shared, $this->michael, $this->admin);
    EsxFixtures::share($this->shared, $this->rafael, $this->admin);
});

it('lists the adjuster\'s own files and the ones shared with it, whatever the filters say', function (): void {
    $this->actingAs($this->michael);
    $names = fn (string $query = '') => collect($this->getJson('/api/esx-files'.$query)->assertOk()->json('data'))->pluck('file_name')->sort()->values()->all();

    expect($names())->toBe(['Michael estimate', 'Office estimate'])
        ->and($names('?uploaded_by='.$this->rafael->uuid))->toBe([])
        ->and($names('?trashed=1'))->toBe([]);
});

it('lists every file for a manager', function (): void {
    $this->actingAs($this->admin)->getJson('/api/esx-files')->assertOk()->assertJsonPath('total', 3);
});

it('answers 403 for another adjuster\'s file, on every verb', function (): void {
    $uuid = $this->theirs->uuid;
    $this->actingAs($this->michael);

    // Web first: an API request leaves sanctum as the default guard for the rest of the test.
    $this->get("/esx-files/{$uuid}")->assertForbidden();
    $this->get("/esx-files/{$uuid}/download")->assertForbidden();
    $this->get("/esx-files/{$uuid}/edit")->assertForbidden();

    $this->getJson("/api/esx-files/{$uuid}")->assertForbidden();
    $this->getJson("/api/esx-files/{$uuid}/download")->assertForbidden();
    $this->putJson("/api/esx-files/{$uuid}", ['file_name' => 'mine now'])->assertForbidden();
    $this->deleteJson("/api/esx-files/{$uuid}")->assertForbidden();
    $this->postJson("/api/esx-files/{$uuid}/restore")->assertForbidden();

    expect($this->theirs->fresh()?->file_name)->toBe('Rafael estimate');
});

it('lets an adjuster read and download a file shared with it but not change it', function (): void {
    $uuid = $this->shared->uuid;
    $this->actingAs($this->michael);

    $this->getJson("/api/esx-files/{$uuid}")->assertOk()->assertJsonPath('data.can_manage', false);
    $this->getJson("/api/esx-files/{$uuid}/download")->assertOk();

    $this->putJson("/api/esx-files/{$uuid}", ['file_name' => 'x'])->assertForbidden();
    $this->deleteJson("/api/esx-files/{$uuid}")->assertForbidden();
    $this->putJson("/api/esx-files/{$uuid}/assignments", ['public_adjuster_uuids' => []])->assertForbidden();
});

it('does not tell a reader who else a shared file was given to', function (): void {
    $this->actingAs($this->michael)
        ->getJson("/api/esx-files/{$this->shared->uuid}")
        ->assertJsonPath('data.assignees', null);

    // The owner and a manager do see them.
    $this->actingAs($this->admin)
        ->getJson("/api/esx-files/{$this->shared->uuid}")
        ->assertJsonCount(2, 'data.assignees');

    $this->actingAs($this->michael)
        ->getJson("/api/esx-files/{$this->mine->uuid}")
        ->assertJsonPath('data.assignees', []);
});

it('does not let a filter reveal who else a shared file was given to', function (): void {
    $this->actingAs($this->michael);

    $this->getJson('/api/esx-files?public_adjuster='.$this->rafael->uuid)->assertJsonPath('total', 0);
    $this->getJson('/api/esx-files?public_adjuster='.$this->michael->uuid)->assertJsonPath('total', 1);

    $this->actingAs($this->admin)->getJson('/api/esx-files?public_adjuster='.$this->rafael->uuid)->assertJsonPath('total', 1);
});

it('lets a manager change and delete any file', function (): void {
    $this->actingAs($this->admin);

    $this->putJson("/api/esx-files/{$this->theirs->uuid}", ['file_name' => 'Renamed'])->assertOk();
    $this->getJson("/api/esx-files/{$this->theirs->uuid}/download")->assertOk();
    $this->deleteJson("/api/esx-files/{$this->theirs->uuid}")->assertNoContent();
});

it('hides a deleted file from the people it was shared with', function (): void {
    $this->shared->delete();
    $this->actingAs($this->michael);

    $this->getJson('/api/esx-files')->assertJsonPath('total', 1);
    $this->getJson("/api/esx-files/{$this->shared->uuid}")->assertForbidden();
    $this->getJson("/api/esx-files/{$this->shared->uuid}/download")->assertNotFound();
});

it('deletes and restores an own file with an audit trail', function (): void {
    $uuid = $this->mine->uuid;
    $this->actingAs($this->michael);

    $this->deleteJson("/api/esx-files/{$uuid}")->assertNoContent();
    $this->getJson('/api/esx-files')->assertJsonPath('total', 1);
    $this->getJson('/api/esx-files?trashed=1')->assertJsonPath('total', 1)->assertJsonPath('data.0.file_name', 'Michael estimate');

    $this->postJson("/api/esx-files/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
    $this->postJson("/api/esx-files/{$uuid}/restore")->assertNotFound();

    expect(Activity::query()->where('event', 'deleted')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'restored')->count())->toBe(1)
        // Soft delete keeps the object so a restore is whole.
        ->and(Storage::disk('r2_private')->exists($this->mine->file_path))->toBeTrue();
});

it('bulk-deletes and restores only the caller\'s own files', function (): void {
    $this->actingAs($this->michael);
    $all = [$this->mine->uuid, $this->theirs->uuid, $this->shared->uuid];

    $this->postJson('/api/esx-files/bulk-delete', ['uuids' => $all])->assertOk()->assertJsonPath('affected', 1);

    expect($this->mine->fresh()?->trashed())->toBeTrue()
        ->and($this->theirs->fresh()?->trashed())->toBeFalse()
        ->and($this->shared->fresh()?->trashed())->toBeFalse();

    $this->postJson('/api/esx-files/bulk-restore', ['uuids' => $all])->assertOk()->assertJsonPath('affected', 1);

    expect($this->mine->fresh()?->trashed())->toBeFalse();
});

it('validates a bulk request', function (): void {
    $this->actingAs($this->michael);

    $this->postJson('/api/esx-files/bulk-delete', [])->assertStatus(422)->assertJsonValidationErrors('uuids');
    $this->postJson('/api/esx-files/bulk-delete', ['uuids' => ['nope']])->assertStatus(422)->assertJsonValidationErrors('uuids.0');
    $this->postJson('/api/esx-files/bulk-delete', ['uuids' => array_fill(0, 501, (string) fake()->uuid())])->assertStatus(422);
});

it('limits an owner who may export to what it can see', function (): void {
    $csv = $this->actingAs($this->michael)->get('/api/esx-files/export/csv')->assertOk()->streamedContent();

    expect($csv)->toContain('Michael estimate', 'Office estimate')->not->toContain('Rafael estimate');
});

it('hides the adjusters of a shared file from a reader in an export', function (): void {
    $csv = $this->actingAs($this->michael)->get('/api/esx-files/export/csv')->streamedContent();
    $manager = $this->actingAs($this->admin)->get('/api/esx-files/export/csv')->streamedContent();

    expect($csv)->not->toContain($this->rafael->name)
        ->and($manager)->toContain($this->rafael->name);
});

it('neutralises a spreadsheet formula in a file name', function (): void {
    $this->mine->update(['file_name' => '=HYPERLINK("http://evil")']);

    $csv = $this->actingAs($this->michael)->get('/api/esx-files/export/csv')->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")->not->toContain(',=HYPERLINK');
});

it('exports as xlsx and pdf, and audits each export once', function (string $format, string $type): void {
    $response = $this->actingAs($this->admin)->get("/api/esx-files/export/{$format}")->assertOk();

    // A spreadsheet streams; a PDF is rendered in the request.
    $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : $response->getContent();

    expect((string) $response->headers->get('Content-Type'))->toContain($type)
        ->and(Activity::query()->where('event', 'esx_file.exported')->count())->toBe(1);
})->with([
    'xlsx' => ['xlsx', 'spreadsheetml'],
    'pdf' => ['pdf', 'pdf'],
]);

it('rejects an unknown export format', function (): void {
    $this->actingAs($this->admin)->getJson('/api/esx-files/export/docx')->assertNotFound();
});

it('filters and sorts the list', function (): void {
    $this->actingAs($this->admin);

    $this->getJson('/api/esx-files?search=rafael')->assertJsonPath('total', 1);
    $this->getJson('/api/esx-files?search=estimate&sort=file_name')->assertJsonPath('data.0.file_name', 'Michael estimate');
    $this->getJson('/api/esx-files?sort=-file_name')->assertJsonPath('data.0.file_name', 'Rafael estimate');
    $this->getJson('/api/esx-files?date_from='.now()->addDay()->toDateString())->assertJsonPath('total', 0);
    $this->getJson('/api/esx-files?date_from=2026-02-01&date_to=2026-01-01')->assertStatus(422);
    $this->getJson('/api/esx-files?sort=file_path')->assertStatus(422);
    $this->getJson('/api/esx-files?per_page=101')->assertStatus(422);
});

it('searches a literal percent sign and underscore, not as wildcards', function (): void {
    $this->actingAs($this->admin);

    $this->getJson('/api/esx-files?search=%25')->assertJsonPath('total', 0);
    $this->getJson('/api/esx-files?search=_')->assertJsonPath('total', 0);
});

it('loads a page of files in a constant number of queries', function (): void {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->getJson('/api/esx-files?per_page=100')->assertOk();

        return count(DB::getQueryLog());
    };

    $count();
    $before = $count();

    foreach (range(1, 10) as $n) {
        $file = EsxFixtures::file($this->michael, "Extra {$n}");
        EsxFixtures::share($file, $this->rafael, $this->admin);
    }

    expect($count())->toBe($before);
});

it('keeps the owner rule in one permission: a role with write rights alone stays limited', function (): void {
    expect(EsxFile::restrictedOwnerId($this->michael))->toBe($this->michael->id)
        ->and(EsxFile::restrictedOwnerId($this->admin))->toBeNull();

    $this->michael->givePermissionTo('ASSIGN_ESX_FILE');

    expect(EsxFile::restrictedOwnerId($this->michael->fresh()))->toBe($this->michael->id);
});
