<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\EsxFiles\Actions\SaveEsxFileAction;
use Modules\EsxFiles\Models\EsxFile;
use Modules\EsxFiles\Tests\Support\EsxFixtures;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2_private');
    $this->withoutVite();
    $this->seed(RolePermissionSeeder::class);

    $this->adjuster = EsxFixtures::user('PUBLIC_ADJUSTER');
    $this->admin = EsxFixtures::user('ADMIN');
});

/** @return list<string> every object on the private disk */
function esxObjects(): array
{
    return Storage::disk('r2_private')->allFiles();
}

it('refuses a guest on every surface', function (): void {
    $this->get('/esx-files')->assertRedirect('/login');
    $this->getJson('/api/esx-files')->assertUnauthorized();
    $this->postJson('/api/esx-files')->assertUnauthorized();
});

it('refuses a user without the permission with 403', function (): void {
    $this->actingAs(User::factory()->create());

    $this->getJson('/api/esx-files')->assertForbidden();
    $this->post('/api/esx-files', ['file' => EsxFixtures::upload()], ['Accept' => 'application/json'])->assertForbidden();
    $this->getJson('/api/esx-files/export/csv')->assertForbidden();
});

it('lets a public adjuster upload an estimate it then owns', function (): void {
    $response = $this->actingAs($this->adjuster)
        ->post('/api/esx-files', ['file' => EsxFixtures::upload('Smith claim.esx')], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.file_name', 'Smith claim')
        ->assertJsonPath('data.uploader.value', $this->adjuster->uuid)
        ->assertJsonPath('data.can_manage', true)
        // Neither the object key nor a numeric id leaves the server.
        ->assertJsonMissingPath('data.file_path')
        ->assertJsonMissingPath('data.id');

    $file = EsxFile::query()->where('uuid', $response->json('data.uuid'))->firstOrFail();

    expect($file->uploaded_by)->toBe($this->adjuster->id)
        ->and($file->file_size)->toBeGreaterThan(0)
        ->and(esxObjects())->toBe([$file->file_path])
        ->and($file->file_path)->toStartWith('esx-files/')
        ->and(Activity::query()->where('subject_id', $file->id)->where('event', 'created')->exists())->toBeTrue();
});

it('names the upload after its file unless a name is typed', function (): void {
    $this->actingAs($this->adjuster);
    $upload = fn (array $extra = []) => $this->post(
        '/api/esx-files',
        ['file' => EsxFixtures::upload('2026-01 Roof.esx'), ...$extra],
        ['Accept' => 'application/json'],
    );

    $upload()->assertCreated()->assertJsonPath('data.file_name', '2026-01 Roof');
    $upload(['file_name' => '  Jones   water loss '])->assertCreated()->assertJsonPath('data.file_name', 'Jones water loss');
});

it('answers a malformed id with 404 before it reaches the model', function (): void {
    $this->actingAs($this->adjuster)->getJson('/api/esx-files/not-a-uuid')->assertNotFound();
});

it('rejects anything that is not an ESX estimate, and stores nothing', function (string $name, string $content, string $entry): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'esx');

    if ($entry === '') {
        file_put_contents($path, $content);
        $upload = new UploadedFile($path, $name, null, null, true);
    } else {
        $upload = EsxFixtures::upload($name, $entry);
    }

    $this->actingAs($this->adjuster)
        ->post('/api/esx-files', ['file' => $upload], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');

    expect(esxObjects())->toBe([])->and(EsxFile::query()->count())->toBe(0);
})->with([
    'plain text named .esx' => ['claim.esx', 'hello', ''],
    'a zip that is not an estimate' => ['claim.esx', 'x', 'readme.txt'],
    'an estimate with the wrong extension' => ['claim.zip', 'x', 'XACTDOC.XML'],
    'an executable named .esx' => ['claim.esx', "MZ\x90\x00", ''],
]);

it('accepts both estimate entry names, whatever their case', function (string $entry): void {
    $this->actingAs($this->adjuster)
        ->post('/api/esx-files', ['file' => EsxFixtures::upload('a.esx', $entry)], ['Accept' => 'application/json'])
        ->assertCreated();
})->with(['XACTDOC.ZIPXML', 'XACTDOC.XML', 'xactdoc.zipxml']);

it('rejects bad input with 422', function (): void {
    $this->actingAs($this->adjuster);
    $post = fn (array $body) => $this->post('/api/esx-files', $body, ['Accept' => 'application/json']);

    $post([])->assertStatus(422)->assertJsonValidationErrors('file');
    $post(['file' => EsxFixtures::upload(), 'file_name' => 'a/b'])->assertStatus(422)->assertJsonValidationErrors('file_name');
    $post(['file' => EsxFixtures::upload(), 'file_name' => str_repeat('x', 201)])->assertStatus(422)->assertJsonValidationErrors('file_name');
    $post(['file' => UploadedFile::fake()->create('big.esx', 102_401)])->assertStatus(422)->assertJsonValidationErrors('file');
});

it('replaces the file and removes the old object only after the commit', function (): void {
    $file = EsxFixtures::file($this->adjuster, 'Estimate');
    $old = $file->file_path;

    $this->actingAs($this->adjuster)
        ->post("/api/esx-files/{$file->uuid}", [
            '_method' => 'PUT',
            'file' => EsxFixtures::upload('v2.esx'),
            'file_name' => 'Estimate v2',
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.file_name', 'Estimate v2');

    $file->refresh();

    expect($file->file_path)->not->toBe($old)
        ->and(esxObjects())->toBe([$file->file_path])
        ->and(Activity::query()->where('subject_id', $file->id)->where('event', 'updated')->exists())->toBeTrue();
});

it('keeps the owner when a manager replaces the file', function (): void {
    $file = EsxFixtures::file($this->adjuster);

    $this->actingAs($this->admin)
        ->post("/api/esx-files/{$file->uuid}", ['_method' => 'PUT', 'file' => EsxFixtures::upload()], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.uploader.value', $this->adjuster->uuid);

    expect($file->fresh()?->uploaded_by)->toBe($this->adjuster->id);
});

it('renames without touching the object', function (): void {
    $file = EsxFixtures::file($this->adjuster, 'Old');

    $this->actingAs($this->adjuster)
        ->putJson("/api/esx-files/{$file->uuid}", ['file_name' => 'New'])
        ->assertOk()
        ->assertJsonPath('data.file_name', 'New');

    expect(esxObjects())->toBe([$file->file_path]);
});

it('cannot edit a deleted file', function (): void {
    $file = EsxFixtures::file($this->adjuster);
    $file->delete();

    $this->actingAs($this->adjuster)->putJson("/api/esx-files/{$file->uuid}", ['file_name' => 'x'])->assertNotFound();
});

it('removes the object it wrote when the database refuses the row', function (): void {
    $ghost = new User;
    $ghost->id = 9_999_999;

    expect(fn () => app(SaveEsxFileAction::class)->execute($ghost, ['file_name' => 'Orphan'], EsxFixtures::upload()))
        ->toThrow(QueryException::class);

    expect(esxObjects())->toBe([]);
});
