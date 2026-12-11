<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\AllianceCompanySeeder;
use Database\Seeders\DocumentTemplateSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\W9TemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Models\DocumentTemplate;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Modules\DocumentTemplates\Models\DocumentTemplateAlliance;
use Modules\TaxDocuments\Support\W9Template;

uses(RefreshDatabase::class);

/** @return list<string> the stored files other than the blank W-9 the seeder also puts there */
function contractFiles(): array
{
    return array_values(array_filter(
        Storage::disk('r2_private')->allFiles(),
        static fn (string $file): bool => ! str_starts_with($file, 'tax-documents/'),
    ));
}

const SEEDED_FILES = [
    '15-AQUASHIELD-AGREEMENT-SAMPLE.html',
    '1- Michael ICC Texas Agreement.html',
    '1-2-RAFAEL TEXAS LOR-2.html',
    'CLAIMPAY-AGREEMENT.html',
];

/*
 * Stand-in files under the real names: the client documents are not part of the
 * repository.
 */
beforeEach(function (): void {
    Storage::fake('r2_private');
    $this->folder = storage_path('framework/testing/document-templates-seed');
    File::ensureDirectoryExists($this->folder);

    foreach (SEEDED_FILES as $name) {
        File::put($this->folder.'/'.$name, '<!DOCTYPE html><html><body>${client_names}</body></html>');
    }

    config(['seed.document_templates_path' => $this->folder, 'seed.user_password' => 'a-local-demo-password']);
});

afterEach(fn () => File::deleteDirectory($this->folder));

it('gives each adjuster its own file and the company its agreement', function (): void {
    $this->seed([RolePermissionSeeder::class, UserSeeder::class, AllianceCompanySeeder::class]);

    $this->seed(DocumentTemplateSeeder::class);
    $this->seed(DocumentTemplateSeeder::class);

    $owners = DocumentTemplateAdjuster::query()
        ->with('publicAdjuster')
        ->get()
        ->mapWithKeys(fn (DocumentTemplateAdjuster $template): array => [
            $template->template_name_adjuster => $template->publicAdjuster->email,
        ])
        ->all();

    expect($owners)->toEqual([
        'Michael ICC Texas Agreement' => config('seed.public_adjusters.michael'),
        'Rafael Texas LOR' => config('seed.public_adjusters.rafael'),
    ])
        ->and(DocumentTemplateAlliance::query()->with('allianceCompany')->sole()->allianceCompany->alliance_company_name)->toBe('Claim Pay')
        ->and(TemplateKind::General->query()->count())->toBe(1)
        ->and(contractFiles())->toHaveCount(4);
});

it('does not bring back a deleted template', function (): void {
    $this->seed([RolePermissionSeeder::class, UserSeeder::class]);
    $this->seed(DocumentTemplateSeeder::class);
    TemplateKind::Adjuster->query()->get()->each->delete();

    $this->seed(DocumentTemplateSeeder::class);

    // The two deleted files are kept, next to the company one.
    expect(TemplateKind::Adjuster->query()->count())->toBe(0)
        ->and(contractFiles())->toHaveCount(3);
});

it('leaves an owner that already has a document as it is', function (): void {
    $this->seed([RolePermissionSeeder::class, UserSeeder::class]);
    $michael = User::query()->where('email', config('seed.public_adjusters.michael'))->firstOrFail();
    DocumentTemplateAdjuster::factory()->create(['public_adjuster_id' => $michael->id, 'template_name_adjuster' => 'Uploaded by hand']);

    $this->seed(DocumentTemplateSeeder::class);

    // Michael's file was not kept; Rafael's and the company one were.
    expect(TemplateKind::Adjuster->query()->count())->toBe(2)
        ->and(contractFiles())->toHaveCount(2);
});

it('skips what it cannot place instead of failing', function (): void {
    // No alliance company, and the only account has no PUBLIC_ADJUSTER role.
    User::factory()->create(['email' => config('seed.public_adjusters.michael')]);

    $this->seed(DocumentTemplateSeeder::class);

    // Only the company agreement needs no owner.
    expect(contractFiles())->toHaveCount(1)
        ->and(TemplateKind::Adjuster->query()->count())->toBe(0)
        ->and(TemplateKind::General->query()->count())->toBe(1);
});

it('records files already in the store without uploading them again', function (): void {
    $this->seed([RolePermissionSeeder::class, UserSeeder::class, AllianceCompanySeeder::class]);
    $keys = [
        'document-templates/15-AQUASHIELD-AGREEMENT-SAMPLE.html',
        'document-template-adjusters/1- Michael ICC Texas Agreement.html',
        'document-template-adjusters/1-2-RAFAEL TEXAS LOR-2.html',
        'document-template-alliances/CLAIMPAY-AGREEMENT.html',
    ];

    foreach ($keys as $key) {
        Storage::disk('r2_private')->put($key, '<!DOCTYPE html><html><body>stored</body></html>');
    }

    File::deleteDirectory($this->folder);
    $this->seed(DocumentTemplateSeeder::class);

    expect([
        DocumentTemplate::query()->value('template_path'),
        ...DocumentTemplateAdjuster::query()->orderBy('template_name_adjuster')->pluck('template_path_adjuster'),
        DocumentTemplateAlliance::query()->value('template_path_alliance'),
    ])->toEqualCanonicalizing($keys)
        ->and(Storage::disk('r2_private')->allFiles())->toEqualCanonicalizing([...$keys, W9Template::STORAGE_KEY]);
});

it('uploads the approved W-9 form, keeps it and replaces any other', function (): void {
    $template = app(W9Template::class);
    $disk = Storage::disk('r2_private');

    $this->seed(W9TemplateSeeder::class);
    expect($disk->get(W9Template::STORAGE_KEY))->toBe($template->bundled());

    $disk->put(W9Template::STORAGE_KEY, '<!DOCTYPE html><html><body>edited</body></html>');
    $this->seed(W9TemplateSeeder::class);

    expect($template->html())->toBe($template->bundled());
});
