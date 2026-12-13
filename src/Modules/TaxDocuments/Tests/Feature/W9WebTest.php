<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\CompanyData\Models\CompanyData;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\TinType;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Certification;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Support\W9CertificationWording;
use Modules\TaxDocuments\Tests\Support\TaxDocumentFixtures;
use Shared\Support\Pagination;

uses(RefreshDatabase::class);

// Obvious placeholders only: a 1x1 picture with a visible pixel, and a number that is not real.
const WEB_SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

const WEB_TIN = '000004321';

beforeEach(function (): void {
    Storage::fake('r2_private');
    TaxDocumentFixtures::storeTemplate();
    $this->seed(RolePermissionSeeder::class);
    $this->admin = TaxDocumentFixtures::user('ADMIN');
    // Only this role may sign for the company.
    $this->signer = TaxDocumentFixtures::user('SUPER_ADMIN');
    CompanyData::query()->forceCreate(['company_name' => 'Example Co', 'user_id' => $this->admin->id]);
});

/** @return array<string, mixed> what the form sends */
function webFields(array $overrides = []): array
{
    return [
        'name' => 'Example Company LLC',
        'tax_classification' => 'llc',
        'llc_classification' => 'S',
        'address' => '100 Sample Street',
        'city' => 'Houston',
        'state' => 'TX',
        'zip_code' => '77000',
        'tin_type' => 'ein',
        'tin' => '00-0004321',
        ...$overrides,
    ];
}

/** A draft with everything signing needs. */
function webDraft(TaxPayee $payee): W9Form
{
    return W9Form::factory()->for($payee, 'payee')->create([
        'name' => 'Example Company LLC',
        'tax_classification' => TaxClassification::Partnership,
        'address' => '100 Sample Street',
        'city' => 'Houston',
        'state' => 'TX',
        'zip_code' => '77000',
        'tin_type' => TinType::Ein,
        'tin' => WEB_TIN,
    ])->refresh();
}

/** @return array<string, mixed> */
function webAcceptance(W9Form $form): array
{
    return [
        'signature_image' => WEB_SIGNATURE,
        'certification' => true,
        'certification_sha256' => W9CertificationWording::sha256(),
        'draft_sha256' => TaxDocumentFixtures::reviewed($form),
    ];
}

it('lists payees for the table, reading the filters the kit writes', function (): void {
    TaxPayee::factory()->create(['display_name' => 'North Roofing']);
    TaxPayee::factory()->create(['display_name' => 'South Tarp']);
    TaxPayee::factory()->create(['display_name' => 'North Individual', 'kind' => PayeeKind::Individual]);

    $this->actingAs($this->admin)->get('/tax-documents?search=north&filter[kind]=vendor')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('TaxDocuments/Index', false)
            ->where('payees.total', 1)
            ->where('payees.data.0.display_name', 'North Roofing')
            ->where('filters.search', 'north')
            ->where('filters.kind', 'vendor')
            ->where('filters.per_page', Pagination::DEFAULT_PER_PAGE)
            ->where('canCreate', true)
            ->where('companyPayeeExists', false));
});

it('refuses a filter it does not know instead of listing everything', function (): void {
    $this->actingAs($this->admin)->get('/tax-documents?filter[kind]=other')->assertSessionHasErrors('kind');
    $this->get('/tax-documents?per_page=101')->assertSessionHasErrors('per_page');
});

it('shows nothing to a user without the right to see tax documents', function (): void {
    $payee = TaxPayee::factory()->create();

    $this->actingAs(User::factory()->create());

    $this->get('/tax-documents')->assertForbidden();
    $this->get("/tax-documents/{$payee->uuid}")->assertForbidden();
    $this->post('/tax-documents', ['kind' => 'vendor', 'display_name' => 'V'])->assertForbidden();
});

it('adds a vendor and renames it', function (): void {
    $this->actingAs($this->admin)->post('/tax-documents', ['kind' => 'vendor', 'display_name' => 'Sample Vendor'])
        ->assertRedirect();

    $payee = TaxPayee::query()->where('display_name', 'Sample Vendor')->sole();

    $this->put("/tax-documents/{$payee->uuid}", ['display_name' => 'Renamed Vendor'])->assertRedirect();
    $this->put("/tax-documents/{$payee->uuid}", ['display_name' => ''])->assertSessionHasErrors('display_name');

    expect($payee->refresh()->display_name)->toBe('Renamed Vendor');
});

it('tells the screen what each user may do with each version', function (): void {
    $company = TaxDocumentFixtures::companyPayee();
    $vendor = TaxPayee::factory()->create();
    $companyDraft = webDraft($company);
    $vendorDraft = webDraft($vendor);

    $this->actingAs($this->admin)->get("/tax-documents/{$company->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('TaxDocuments/Show', false)
            ->where('payee.uuid', $company->uuid)
            ->where('abilities.0.uuid', $companyDraft->uuid)
            ->where('abilities.0.edit', true)
            ->where('abilities.0.delete', true)
            // The signing right is not ADMIN's.
            ->where('abilities.0.sign', false)
            ->where('abilities.0.download', true)
            ->where('formTimezone', 'America/Chicago')
            // A scan replaces the company's form in force, so it is the signer's too.
            ->where('abilities.0.file_signed_copy', false)
            ->where('canCreateDraft', false)
            // The company's name is read from the company data.
            ->where('canRename', false));

    // Nobody may sign for a vendor, and ADMIN cannot take its file.
    $this->actingAs($this->signer)->get("/tax-documents/{$vendor->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('abilities.0.uuid', $vendorDraft->uuid)
            ->where('abilities.0.sign', false)
            ->where('abilities.0.download', true));
    $this->actingAs($this->admin)->get("/tax-documents/{$vendor->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('abilities.0.download', false)
            ->where('abilities.0.file_signed_copy', false)
            ->where('canRename', true));

    $this->actingAs($this->signer)->get("/tax-documents/{$company->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('abilities.0.sign', true)
            ->where('abilities.0.file_signed_copy', true));
});

it('sends the number masked and never whole', function (): void {
    $form = webDraft(TaxPayee::factory()->create());

    $response = $this->actingAs($this->admin)->get("/tax-documents/w9-forms/{$form->uuid}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('TaxDocuments/Edit', false)
            ->where('form.masked_tin', '**-***4321')
            ->where('form.status', 'draft'));

    expect($response->getContent())->not->toContain(WEB_TIN)
        ->and($this->get("/tax-documents/{$form->payee->uuid}")->getContent())->not->toContain(WEB_TIN);
});

it('starts the next version filled from the signed one, or continues the draft that exists', function (): void {
    $payee = TaxPayee::factory()->create();
    $this->actingAs($this->admin);

    $this->get("/tax-documents/{$payee->uuid}/w9-forms/create")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('TaxDocuments/Create', false)->where('payee.uuid', $payee->uuid));

    $this->post("/tax-documents/{$payee->uuid}/w9-forms", webFields())->assertRedirect("/tax-documents/{$payee->uuid}");
    $draft = $payee->forms()->sole();

    expect($draft->status)->toBe(W9Status::Draft);

    $this->get("/tax-documents/{$payee->uuid}/w9-forms/create")->assertRedirect("/tax-documents/w9-forms/{$draft->uuid}/edit");
    $this->post("/tax-documents/{$payee->uuid}/w9-forms", webFields())->assertSessionHasErrors('payee');
});

it('never writes the number or the signature into the session when a save is refused', function (): void {
    $payee = TaxPayee::factory()->create();

    $this->actingAs($this->admin)->post("/tax-documents/{$payee->uuid}/w9-forms", webFields(['zip_code' => 'abc']))
        ->assertSessionHasErrors('zip_code')
        // The rest is flashed, so the check above means something.
        ->assertSessionHas('_old_input.name', 'Example Company LLC')
        ->assertSessionMissing('_old_input.tin');

    $form = webDraft(TaxDocumentFixtures::companyPayee());

    $this->actingAs($this->signer)->post("/tax-documents/w9-forms/{$form->uuid}/sign", [...webAcceptance($form), 'certification' => false])
        ->assertSessionHasErrors('certification')
        ->assertSessionMissing('_old_input.signature_image');
});

it('saves and deletes a draft, and refuses both once it is signed', function (): void {
    $payee = TaxPayee::factory()->create();
    $this->actingAs($this->admin)->post("/tax-documents/{$payee->uuid}/w9-forms", webFields());
    $draft = $payee->forms()->sole();

    $this->put("/tax-documents/w9-forms/{$draft->uuid}", ['business_name' => 'Trade Name'])->assertRedirect("/tax-documents/{$payee->uuid}");
    expect($draft->refresh()->business_name)->toBe('Trade Name');

    $this->delete("/tax-documents/w9-forms/{$draft->uuid}")->assertRedirect("/tax-documents/{$payee->uuid}");
    expect(W9Form::query()->whereKey($draft->id)->exists())->toBeFalse();

    $closed = W9Form::factory()->for($payee, 'payee')->create(['status' => W9Status::Signed, 'signed_at' => now(), 'signed_by_name' => 'Vendor Owner']);

    $this->get("/tax-documents/w9-forms/{$closed->uuid}/edit")->assertForbidden();
    $this->put("/tax-documents/w9-forms/{$closed->uuid}", ['business_name' => 'Changed'])->assertForbidden();
    $this->delete("/tax-documents/w9-forms/{$closed->uuid}")->assertForbidden();
});

it('lets only the signer sign for the company, on screen', function (): void {
    $form = webDraft(TaxDocumentFixtures::companyPayee());

    $this->actingAs($this->admin)->get("/tax-documents/w9-forms/{$form->uuid}/sign")->assertForbidden();
    $this->post("/tax-documents/w9-forms/{$form->uuid}/sign", webAcceptance($form))->assertForbidden();

    $this->actingAs($this->signer)->get("/tax-documents/w9-forms/{$form->uuid}/sign")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('TaxDocuments/Sign', false)
            ->where('certification.sha256', W9CertificationWording::sha256())
            ->where('certification.item2_struck', false)
            ->where('certification.draft_sha256', $form->contentSha256())
            ->where('signerName', $this->signer->name)
            ->where('form.uuid', $form->uuid));

    $this->post("/tax-documents/w9-forms/{$form->uuid}/sign", webAcceptance($form))
        ->assertRedirect("/tax-documents/{$form->payee->uuid}")
        ->assertSessionHas('status', 'The W-9 is signed.');

    expect($form->refresh()->status)->toBe(W9Status::Signed)
        ->and(W9Certification::query()->count())->toBe(1);
    $this->get("/tax-documents/w9-forms/{$form->uuid}/sign")->assertForbidden();
});

it('shows no signing screen for a vendor, whoever asks', function (): void {
    $form = webDraft(TaxPayee::factory()->create());

    $this->actingAs($this->signer)->get("/tax-documents/w9-forms/{$form->uuid}/sign")->assertForbidden();
    $this->post("/tax-documents/w9-forms/{$form->uuid}/sign", webAcceptance($form))->assertForbidden();
});

it('files the scan of a form its payee signed on paper', function (): void {
    $form = webDraft(TaxPayee::factory()->create());

    $this->actingAs($this->signer)->post(
        "/tax-documents/w9-forms/{$form->uuid}/signed-copy",
        ['file' => UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-1.7'), 'signed_by_name' => 'Vendor Owner', 'signed_on' => '2026-12-01'],
    )->assertRedirect("/tax-documents/{$form->payee->uuid}")->assertSessionHas('status', 'The signed copy is filed.');

    expect($form->refresh()->status)->toBe(W9Status::Signed)
        ->and($form->signed_by_name)->toBe('Vendor Owner')
        ->and(W9Certification::query()->count())->toBe(0);
});

it('hands out the PDF only to those who may take it, and never cached', function (): void {
    $company = webDraft(TaxDocumentFixtures::companyPayee());
    $vendor = webDraft(TaxPayee::factory()->create());

    $this->actingAs($this->admin)->get("/tax-documents/w9-forms/{$company->uuid}/pdf")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Cache-Control', 'no-store, private');
    // The vendor's file prints a number ADMIN may not see.
    $this->get("/tax-documents/w9-forms/{$vendor->uuid}/pdf")->assertForbidden();

    expect(DB::table('w9_forms')->where('uuid', $company->uuid)->value('tin'))->not->toContain(WEB_TIN);
});

it('sends a guest to the sign-in page, on every screen and every write', function (string $method, string $path): void {
    $uuid = '0198a000-0000-7000-8000-000000000000';

    $this->call($method, strtr($path, ['{uuid}' => $uuid]))->assertRedirect('/login');
})->with([
    'list' => ['GET', '/tax-documents'],
    'add payee' => ['POST', '/tax-documents'],
    'payee' => ['GET', '/tax-documents/{uuid}'],
    'rename' => ['PUT', '/tax-documents/{uuid}'],
    'new draft screen' => ['GET', '/tax-documents/{uuid}/w9-forms/create'],
    'new draft' => ['POST', '/tax-documents/{uuid}/w9-forms'],
    'edit screen' => ['GET', '/tax-documents/w9-forms/{uuid}/edit'],
    'save draft' => ['PUT', '/tax-documents/w9-forms/{uuid}'],
    'delete draft' => ['DELETE', '/tax-documents/w9-forms/{uuid}'],
    'signing screen' => ['GET', '/tax-documents/w9-forms/{uuid}/sign'],
    'sign' => ['POST', '/tax-documents/w9-forms/{uuid}/sign'],
    'file signed copy' => ['POST', '/tax-documents/w9-forms/{uuid}/signed-copy'],
    'pdf' => ['GET', '/tax-documents/w9-forms/{uuid}/pdf'],
]);

it('refuses a signature or a scan that is not there, with errors on the fields', function (): void {
    $form = webDraft(TaxDocumentFixtures::companyPayee());

    $this->actingAs($this->signer)->post("/tax-documents/w9-forms/{$form->uuid}/sign", [])
        ->assertSessionHasErrors(['signature_image', 'certification', 'certification_sha256', 'draft_sha256']);
    $this->post("/tax-documents/w9-forms/{$form->uuid}/signed-copy", [])
        ->assertSessionHasErrors(['file', 'signed_by_name', 'signed_on']);

    expect($form->refresh()->status)->toBe(W9Status::Draft)
        ->and(W9Certification::query()->count())->toBe(0);
});

it('reads the versions of a payee once to show it', function (): void {
    $payee = TaxPayee::factory()->create();
    webDraft($payee);

    DB::enableQueryLog();
    $this->actingAs($this->admin)->get("/tax-documents/{$payee->uuid}")->assertOk();
    $reads = collect(DB::getQueryLog())
        ->filter(static fn (array $query): bool => str_contains((string) $query['query'], 'order by "version" desc'))
        ->count();
    DB::disableQueryLog();

    expect($reads)->toBe(1);
});

it('does not offer to rename the company, and refuses it when asked', function (): void {
    $company = TaxDocumentFixtures::companyPayee();

    $this->actingAs($this->admin)->get("/tax-documents/{$company->uuid}")
        ->assertInertia(fn (Assert $page) => $page->where('canRename', false));
    $this->put("/tax-documents/{$company->uuid}", ['display_name' => 'Another Name'])
        ->assertSessionHasErrors('display_name');

    expect($company->refresh()->display_name)->not->toBe('Another Name');
});
