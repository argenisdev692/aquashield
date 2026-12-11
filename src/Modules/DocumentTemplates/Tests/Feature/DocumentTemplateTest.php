<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\DocumentTemplates\Enums\TemplateAbility;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Models\TemplateModel;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2_private');
    // The test environment has no compiled Vite manifest, so no page entry can be resolved.
    $this->withoutVite();
});

dataset('kinds', [
    'general' => [TemplateKind::General],
    'alliance' => [TemplateKind::Alliance],
    'adjuster' => [TemplateKind::Adjuster],
]);

// The company holds a single document, so only these two can list several.
dataset('owned kinds', [
    'alliance' => [TemplateKind::Alliance],
    'adjuster' => [TemplateKind::Adjuster],
]);

/** @param list<TemplateAbility>|null $abilities null grants every ability of every kind */
function templateActor(?array $abilities = null): User
{
    $user = User::factory()->create();

    foreach (TemplateKind::cases() as $kind) {
        foreach ($abilities ?? TemplateAbility::cases() as $ability) {
            $name = $kind->permission($ability)->value;
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            $user->givePermissionTo($name);
        }
    }

    return $user;
}

/** @param array<string, string|null> $fields keyed by wire name */
function templateRow(TemplateKind $kind, array $fields = [], array $attributes = []): TemplateModel
{
    $suffix = match ($kind) {
        TemplateKind::General => '',
        TemplateKind::Alliance => '_alliance',
        TemplateKind::Adjuster => '_adjuster',
    };
    $columns = [];

    foreach ($fields as $name => $value) {
        $columns[$name.$suffix] = $value;
    }

    return $kind->newModel()::factory()->create([...$columns, ...$attributes]);
}

function assignableAdjuster(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::query()->firstOrCreate(['name' => 'PUBLIC_ADJUSTER', 'guard_name' => 'web']));

    return $user;
}

function pdfUpload(string $name = 'Roofing Agreement.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.7\n%%EOF\n");
}

/** @param list<string> $entries zip entry names */
function zipUpload(string $name, array $entries): UploadedFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'tpl');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);

    foreach ($entries as $entry) {
        $zip->addFromString($entry, '<x/>');
    }

    $zip->close();

    return new UploadedFile($path, $name, test: true);
}

/**
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function templatePayload(TemplateKind $kind, array $overrides = []): array
{
    return [
        'template_name' => 'Roofing agreement',
        'template_description' => 'Standard roofing terms',
        'template_type' => 'Agreement',
        'file' => pdfUpload(),
        ...($kind === TemplateKind::Alliance ? ['alliance_company_uuid' => AllianceCompany::factory()->create()->uuid] : []),
        ...($kind === TemplateKind::Adjuster ? ['public_adjuster_uuid' => assignableAdjuster()->uuid] : []),
        ...$overrides,
    ];
}

/* ------------------------------------------------------------- access */

it('keeps guests out of the screens and the API', function (TemplateKind $kind): void {
    $this->get('/'.$kind->slug())->assertRedirect('/login');
    $this->postJson('/'.$kind->slug(), [])->assertUnauthorized();
    $this->getJson('/api/'.$kind->slug())->assertUnauthorized();
})->with('kinds');

it('refuses a signed-in user without the permission', function (TemplateKind $kind): void {
    $row = templateRow($kind);
    $base = '/'.$kind->slug();
    $this->actingAs(User::factory()->create());

    $this->getJson($base)->assertForbidden();
    $this->postJson($base, [])->assertForbidden();
    $this->getJson("{$base}/{$row->uuid}")->assertForbidden();
    $this->getJson("{$base}/{$row->uuid}/download")->assertForbidden();
    $this->getJson("{$base}/export/csv")->assertForbidden();
    $this->putJson("{$base}/{$row->uuid}", [])->assertForbidden();
    $this->deleteJson("{$base}/{$row->uuid}")->assertForbidden();
    $this->postJson("{$base}/bulk-delete", ['uuids' => [$row->uuid]])->assertForbidden();
    $this->getJson('/api'.$base)->assertForbidden();
})->with('kinds');

it('does not let a permission of one kind reach the other', function (): void {
    $user = User::factory()->create();
    $name = TemplateKind::General->permission(TemplateAbility::ViewAny)->value;
    Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    $user->givePermissionTo($name);

    $this->actingAs($user)->getJson('/api/document-templates')->assertOk();
    $this->actingAs($user)->getJson('/api/document-template-alliances')->assertForbidden();
});

/* ------------------------------------------------------------- upload */

it('stores a private file and answers without ids or the object key', function (TemplateKind $kind): void {
    $actor = templateActor();

    $response = $this->actingAs($actor)
        ->post('/api/'.$kind->slug(), templatePayload($kind), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.template_name', 'Roofing agreement')
        ->assertJsonPath('data.file_name', 'roofing-agreement.pdf')
        ->assertJsonPath('data.uploaded_by_name', $actor->name)
        ->assertJsonMissingPath('data.id')
        ->assertJsonMissingPath('data.template_path');

    $template = $kind->query()->findByUuid($response->json('data.uuid'));

    Storage::disk('r2_private')->assertExists($template->path());
    expect($template->path())->toStartWith($kind->slug().'/')
        ->and(Str::isUuid($template->uuid, 7))->toBeTrue()
        ->and(Activity::query()->where('subject_id', $template->id)->where('event', 'created')->exists())->toBeTrue();
})->with('kinds');

it('accepts a Word document', function (): void {
    $file = zipUpload('Estimate.docx', ['[Content_Types].xml', 'word/document.xml']);

    $this->actingAs(templateActor())
        ->post('/api/document-templates', templatePayload(TemplateKind::General, ['file' => $file]), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.file_extension', 'docx');
});

it('rejects a file that is not what its name says', function (Closure $file): void {
    $this->actingAs(templateActor())
        ->post('/api/document-templates', templatePayload(TemplateKind::General, ['file' => $file()]), ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');

    expect(Storage::disk('r2_private')->allFiles())->toBe([]);
})->with([
    'text renamed to pdf' => [fn (): UploadedFile => UploadedFile::fake()->createWithContent('a.pdf', '<?php echo 1;')],
    'plain zip renamed to docx' => [fn (): UploadedFile => zipUpload('a.docx', ['payload.exe'])],
    'docx with macros' => [fn (): UploadedFile => zipUpload('a.docx', ['[Content_Types].xml', 'word/document.xml', 'word/vbaProject.bin'])],
    'other extension' => [fn (): UploadedFile => UploadedFile::fake()->createWithContent('a.php', "%PDF-1.7\n")],
    'over the size limit' => [fn (): UploadedFile => UploadedFile::fake()->createWithContent('a.pdf', '%PDF-'.str_repeat('0', 10_241 * 1024))],
]);

it('validates the required fields', function (TemplateKind $kind): void {
    $this->actingAs(templateActor())
        ->postJson('/'.$kind->slug(), [])
        ->assertStatus(422)
        ->assertJsonValidationErrors([
            'template_name',
            'template_type',
            'file',
            ...($kind === TemplateKind::Alliance ? ['alliance_company_uuid'] : []),
            ...($kind === TemplateKind::Adjuster ? ['public_adjuster_uuid'] : []),
        ]);
})->with('kinds');

it('refuses a deleted alliance company and leaves no object behind', function (): void {
    $company = AllianceCompany::factory()->create();
    $company->delete();

    $this->actingAs(templateActor())
        ->post(
            '/api/document-template-alliances',
            templatePayload(TemplateKind::Alliance, ['alliance_company_uuid' => $company->uuid]),
            ['Accept' => 'application/json'],
        )
        ->assertStatus(422)
        ->assertJsonValidationErrors('alliance_company_uuid');

    // The file was written before the transaction, which then rolled back.
    expect(Storage::disk('r2_private')->allFiles())->toBe([])
        ->and(TemplateKind::Alliance->query()->count())->toBe(0);
});

/* ------------------------------------------------- one per owner */

it('holds one active document per owner', function (TemplateKind $kind): void {
    $this->actingAs(templateActor());
    $payload = templatePayload($kind);
    $upload = fn () => $this->post('/api/'.$kind->slug(), [...$payload, 'file' => pdfUpload()], ['Accept' => 'application/json']);

    $first = $upload()->assertCreated()->json('data.uuid');
    $upload()->assertStatus(422)->assertJsonValidationErrors(array_keys($kind->duplicateMessages()));

    expect($kind->query()->count())->toBe(1)
        ->and(Storage::disk('r2_private')->allFiles())->toHaveCount(1);

    // A deleted one frees the place, and then cannot come back over its successor.
    $this->deleteJson("/api/{$kind->slug()}/{$first}")->assertNoContent();
    $upload()->assertCreated();
    $this->postJson("/api/{$kind->slug()}/{$first}/restore")->assertStatus(422);

    expect($kind->query()->count())->toBe(1);
})->with('kinds');

it('restores none of a selection that would give one owner two documents', function (TemplateKind $kind): void {
    $this->actingAs(templateActor());
    $payload = templatePayload($kind);
    $uuids = [];

    foreach (range(1, 2) as $ignored) {
        $uuid = $this->post('/api/'.$kind->slug(), [...$payload, 'file' => pdfUpload()], ['Accept' => 'application/json'])->json('data.uuid');
        $this->deleteJson("/api/{$kind->slug()}/{$uuid}")->assertNoContent();
        $uuids[] = $uuid;
    }

    $this->postJson('/api/'.$kind->slug().'/bulk-restore', ['uuids' => $uuids])->assertStatus(422);

    expect($kind->query()->count())->toBe(0);
})->with('kinds');

/* ------------------------------------------------------------- update */

it('replaces the file and removes the old one only after the save', function (TemplateKind $kind): void {
    $actor = templateActor();
    $uuid = $this->actingAs($actor)
        ->post('/api/'.$kind->slug(), templatePayload($kind), ['Accept' => 'application/json'])
        ->json('data.uuid');
    $old = $kind->query()->findByUuid($uuid)->path();

    $this->post(
        "/api/{$kind->slug()}/{$uuid}",
        ['_method' => 'PUT', 'file' => pdfUpload('Revised.pdf')],
        ['Accept' => 'application/json'],
    )->assertOk()->assertJsonPath('data.file_name', 'revised.pdf')->assertJsonPath('data.template_name', 'Roofing agreement');

    Storage::disk('r2_private')->assertMissing($old);
    Storage::disk('r2_private')->assertExists($kind->query()->findByUuid($uuid)->path());
})->with('kinds');

it('edits the details without touching the file', function (TemplateKind $kind): void {
    $row = templateRow($kind, ['template_type' => 'Agreement']);

    $this->actingAs(templateActor())
        ->patchJson("/api/{$kind->slug()}/{$row->uuid}", ['template_name' => '  New   name  '])
        ->assertOk()
        ->assertJsonPath('data.template_name', 'New name')
        ->assertJsonPath('data.template_type', 'Agreement');

    expect($kind->query()->findByUuid($row->uuid)->path())->toBe($row->path());
})->with('kinds');

it('keeps a template editable after its company was deleted', function (): void {
    $row = templateRow(TemplateKind::Alliance);
    $company = AllianceCompany::query()->findOrFail($row->getAttribute('alliance_company_id'));
    $company->delete();

    $this->actingAs(templateActor())
        ->putJson("/api/document-template-alliances/{$row->uuid}", [
            'template_name' => 'Renamed',
            'alliance_company_uuid' => $company->uuid,
        ])
        ->assertOk()
        ->assertJsonPath('data.alliance_company.value', $company->uuid);
});

it('answers 404 for an unknown or malformed id', function (TemplateKind $kind): void {
    $actor = templateActor();

    $this->actingAs($actor)->getJson('/api/'.$kind->slug().'/'.Str::uuid7())->assertNotFound();
    $this->actingAs($actor)->getJson('/api/'.$kind->slug().'/1')->assertNotFound();
})->with('kinds');

/* ------------------------------------------------------------- delete */

it('soft deletes, keeps the file and restores', function (TemplateKind $kind): void {
    $row = templateRow($kind);
    Storage::disk('r2_private')->put($row->path(), '%PDF-1.7');
    $base = '/api/'.$kind->slug();
    $this->actingAs(templateActor());

    $this->deleteJson("{$base}/{$row->uuid}")->assertNoContent();
    $this->deleteJson("{$base}/{$row->uuid}")->assertNotFound();
    $this->getJson("{$base}/{$row->uuid}/download")->assertNotFound();
    $this->putJson("{$base}/{$row->uuid}", ['template_name' => 'x'])->assertNotFound();
    $this->getJson("{$base}/{$row->uuid}")->assertOk()->assertJsonPath('data.uuid', $row->uuid);
    Storage::disk('r2_private')->assertExists($row->path());

    $this->postJson("{$base}/{$row->uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
})->with('kinds');

it('bulk deletes and bulk restores with one audit entry per row', function (TemplateKind $kind): void {
    $uuids = [templateRow($kind)->uuid, templateRow($kind)->uuid];
    $this->actingAs(templateActor());

    $this->postJson('/api/'.$kind->slug().'/bulk-delete', ['uuids' => $uuids])->assertOk()->assertJsonPath('affected', 2);
    $this->postJson('/api/'.$kind->slug().'/bulk-restore', ['uuids' => $uuids])->assertOk()->assertJsonPath('affected', 2);
    $this->postJson('/api/'.$kind->slug().'/bulk-delete', ['uuids' => []])->assertStatus(422);

    expect(Activity::query()->where('event', 'deleted')->count())->toBe(2)
        ->and(Activity::query()->where('event', 'restored')->count())->toBe(2);
})->with('owned kinds');

/* ----------------------------------------------------------- download */

it('signs a short-lived link and audits it without the link', function (TemplateKind $kind): void {
    $row = templateRow($kind);
    Storage::disk('r2_private')->put($row->path(), '%PDF-1.7');
    $this->actingAs(templateActor());

    // Web first: an API request leaves sanctum as the default guard for the rest of the test.
    $this->get('/'.$kind->slug()."/{$row->uuid}/download")->assertRedirect();

    $url = $this->getJson('/api/'.$kind->slug()."/{$row->uuid}/download")
        ->assertOk()
        ->assertJsonStructure(['url', 'expires_at'])
        ->json('url');

    $entries = Activity::query()->where('event', $kind->auditEvent('downloaded'))->get();
    expect($entries)->toHaveCount(2)
        ->and(json_encode($entries->first()?->properties))->not->toContain($url);
})->with('kinds');

/* --------------------------------------------------------------- list */

it('combines the filters', function (TemplateKind $kind): void {
    $uploader = User::factory()->create();
    $match = templateRow($kind, ['template_name' => 'Roof repair', 'template_type' => 'Estimate'], [
        'uploaded_by' => $uploader->id,
        'created_at' => '2026-03-10 23:59:00',
    ]);
    templateRow($kind, ['template_name' => 'Roof repair', 'template_type' => 'Agreement'], ['created_at' => '2026-03-10 12:00:00']);
    templateRow($kind, ['template_name' => 'Mold report', 'template_type' => 'Estimate'], ['created_at' => '2026-04-02 12:00:00']);
    $this->actingAs(templateActor());
    $list = fn (array $query) => $this->getJson('/api/'.$kind->slug().'?'.http_build_query($query))->assertOk();

    $list(['search' => 'roof', 'type' => 'Estimate', 'uploaded_by' => $uploader->uuid, 'date_from' => '2026-03-10', 'date_to' => '2026-03-10'])
        ->assertJsonPath('total', 1)
        ->assertJsonPath('data.0.uuid', $match->uuid);

    // Either end of the window works alone.
    $list(['date_from' => '2026-04-01'])->assertJsonPath('total', 1);
    $list(['date_to' => '2026-03-10'])->assertJsonPath('total', 2);
    $list(['sort' => 'template_name'])->assertJsonPath('data.0.template_name', 'Mold report');
    $list([])->assertJsonPath('data.0.template_name', 'Mold report');
    $list(['search' => '%'])->assertJsonPath('total', 0);

    if ($kind === TemplateKind::Alliance) {
        $company = AllianceCompany::query()->findOrFail($match->getAttribute('alliance_company_id'));
        $list(['alliance_company' => $company->uuid])->assertJsonPath('total', 1);
    }

    if ($kind === TemplateKind::Adjuster) {
        $owner = User::query()->findOrFail($match->getAttribute('public_adjuster_id'));
        $list(['public_adjuster' => $owner->uuid])->assertJsonPath('total', 1);
    }
})->with('owned kinds');

it('rejects an unsafe sort, an oversized page and a reversed window', function (array $query, string $field): void {
    $this->actingAs(templateActor())
        ->getJson('/api/document-templates?'.http_build_query($query))
        ->assertStatus(422)
        ->assertJsonValidationErrors($field);
})->with([
    [['sort' => 'template_path'], 'sort'],
    [['per_page' => 101], 'per_page'],
    [['date_from' => '2026-02-02', 'date_to' => '2026-02-01'], 'date_to'],
]);

it('lists with the same number of queries for two rows or six', function (TemplateKind $kind): void {
    $actor = templateActor();
    $count = function () use ($actor, $kind): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($actor->fresh())->getJson('/api/'.$kind->slug())->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    templateRow($kind, [], ['uploaded_by' => $actor->id]);
    templateRow($kind, [], ['uploaded_by' => $actor->id]);
    $two = $count();

    foreach (range(1, 4) as $ignored) {
        templateRow($kind, [], ['uploaded_by' => User::factory()->create()->id]);
    }

    expect($count())->toBe($two);
})->with('owned kinds');

it('hands the screens their props', function (TemplateKind $kind): void {
    $row = templateRow($kind, ['template_type' => 'Estimate']);
    $this->actingAs(templateActor());

    $this->get('/'.$kind->slug())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component($kind->page().'/Index', false)
        ->where('templates.total', 1)
        ->where('types', ['Estimate'])
        ->where('canExport', true)
        ->has('filters'));

    $this->get('/'.$kind->slug()."/{$row->uuid}")->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component($kind->page().'/Show', false)
        ->where('template.data.uuid', $row->uuid)
        ->where('canRestore', false));

    $this->get('/'.$kind->slug().'/create')->assertOk();
    $this->get('/'.$kind->slug()."/{$row->uuid}/edit")->assertOk();
})->with('kinds');

it('creates and deletes from the web with a flash message', function (TemplateKind $kind): void {
    $this->actingAs(templateActor());

    $this->post('/'.$kind->slug(), templatePayload($kind))->assertSessionHasNoErrors()->assertRedirect();
    $uuid = $kind->query()->firstOrFail()->uuid;

    $this->delete('/'.$kind->slug()."/{$uuid}")->assertRedirect()->assertSessionHas('status');
    $this->patch('/'.$kind->slug()."/{$uuid}/restore")->assertRedirect()->assertSessionHas('status');
})->with('kinds');

/* ------------------------------------------------------------- export */

it('exports the filtered rows as CSV with formulas disarmed', function (TemplateKind $kind): void {
    templateRow($kind, ['template_name' => '=HYPERLINK("x")', 'template_type' => 'Estimate']);
    templateRow($kind, ['template_name' => 'Left out', 'template_type' => 'Agreement']);
    $this->actingAs(templateActor());

    $csv = $this->get('/api/'.$kind->slug().'/export/csv?type=Estimate')->assertOk()->streamedContent();

    expect($csv)->toContain("'=HYPERLINK")
        ->not->toContain('Left out')
        ->not->toContain($kind->slug().'/')
        ->and(Activity::query()->where('event', $kind->auditEvent('exported'))->count())->toBe(1);
})->with('owned kinds');

it('exports XLSX and PDF', function (TemplateKind $kind): void {
    templateRow($kind);
    $this->actingAs(templateActor());

    expect($this->get('/'.$kind->slug().'/export/xlsx')->assertOk()->streamedContent())->toStartWith('PK');
    $this->get('/'.$kind->slug().'/export/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->getJson('/'.$kind->slug().'/export/exe')->assertNotFound();
})->with('kinds');
