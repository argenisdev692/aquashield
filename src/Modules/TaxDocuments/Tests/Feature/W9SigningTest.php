<?php

declare(strict_types=1);

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\TaxDocuments\Actions\SignW9Action;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\TinType;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Certification;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Support\W9CertificationWording;
use Modules\TaxDocuments\Support\W9Template;
use Modules\TaxDocuments\Tests\Support\TaxDocumentFixtures;
use Shared\Domain\Enums\Permission;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// A 1x1 picture with a visible pixel.
const SIGNING_IMAGE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

beforeEach(function (): void {
    Storage::fake('r2_private');
    TaxDocumentFixtures::storeTemplate();
    $this->seed(RolePermissionSeeder::class);
});

/** @param array<string, mixed> $fields */
function completeDraft(TaxPayee $payee, array $fields = []): W9Form
{
    return W9Form::factory()->for($payee, 'payee')->create([
        'name' => 'Example Company LLC',
        'tax_classification' => TaxClassification::Partnership,
        'address' => '100 Sample Street',
        'city' => 'Houston',
        'state' => 'TX',
        'zip_code' => '77000',
        ...$fields,
    ])->refresh();
}

/** @return array<string, mixed> */
function acceptance(W9Form $form): array
{
    return [
        'signature_image' => SIGNING_IMAGE,
        'certification' => true,
        'certification_sha256' => W9CertificationWording::sha256(),
        'draft_sha256' => TaxDocumentFixtures::reviewed($form),
    ];
}

it('lets no role sign or read the certification for a vendor or an individual', function (PayeeKind $kind): void {
    $form = completeDraft(TaxPayee::factory()->create(['kind' => $kind]));
    $superAdmin = TaxDocumentFixtures::user('SUPER_ADMIN');

    $this->actingAs($superAdmin, 'web')->getJson("/api/w9-forms/{$form->uuid}/certification")->assertForbidden();
    $this->postJson("/api/w9-forms/{$form->uuid}/sign", acceptance($form))->assertForbidden();

    // Not only the route: the action refuses whoever calls it.
    expect(fn () => app(SignW9Action::class)->electronically($form, SIGNING_IMAGE, TaxDocumentFixtures::reviewed($form), $superAdmin, null, null))
        ->toThrow(AuthorizationException::class)
        ->and(W9Certification::query()->count())->toBe(0)
        ->and(TaxDocumentFixtures::signedFiles())->toBe([]);
})->with([
    'vendor' => PayeeKind::Vendor,
    'individual' => PayeeKind::Individual,
]);

it('takes its own permission to sign for the company', function (): void {
    $form = completeDraft(TaxDocumentFixtures::companyPayee());
    $admin = TaxDocumentFixtures::user('ADMIN');

    $this->actingAs($admin, 'web')->postJson("/api/w9-forms/{$form->uuid}/sign", acceptance($form))->assertForbidden();

    $admin->givePermissionTo(Permission::SignTaxDocument->value);

    $this->actingAs($admin->fresh(), 'web')->postJson("/api/w9-forms/{$form->uuid}/sign", acceptance($form))->assertOk();
});

it('shows the wording to accept and refuses any other', function (): void {
    $form = completeDraft(TaxDocumentFixtures::companyPayee(), ['backup_withholding' => true]);
    $this->actingAs(TaxDocumentFixtures::user('SUPER_ADMIN'), 'web');

    $this->getJson("/api/w9-forms/{$form->uuid}/certification")->assertOk()
        ->assertJsonPath('data.revision', '2024-03')
        ->assertJsonPath('data.wording', W9CertificationWording::text())
        ->assertJsonPath('data.sha256', W9CertificationWording::sha256())
        ->assertJsonPath('data.item2_struck', true);

    $this->postJson("/api/w9-forms/{$form->uuid}/sign", [...acceptance($form), 'certification_sha256' => hash('sha256', 'other words')])
        ->assertJsonValidationErrors('certification_sha256');
    $this->postJson("/api/w9-forms/{$form->uuid}/sign", [...acceptance($form), 'certification' => false])
        ->assertJsonValidationErrors('certification');
    $this->postJson("/api/w9-forms/{$form->uuid}/sign", [...acceptance($form), 'signed_by_name' => 'Somebody Else'])
        ->assertJsonValidationErrors('signed_by_name');

    expect(W9Certification::query()->count())->toBe(0);
});

it('does not sign a draft that changed after the signer reviewed it', function (array $change): void {
    $form = completeDraft(TaxDocumentFixtures::companyPayee(), ['tin_type' => TinType::Ein, 'tin' => '000004321']);
    $this->actingAs(TaxDocumentFixtures::user('SUPER_ADMIN'), 'web');

    $reviewed = $this->getJson("/api/w9-forms/{$form->uuid}/certification")->assertOk()->json('data.draft_sha256');
    W9Form::query()->findOrFail($form->id)->update($change);

    $this->postJson("/api/w9-forms/{$form->uuid}/sign", [...acceptance($form), 'draft_sha256' => $reviewed])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('draft_sha256');

    expect($form->refresh()->status->value)->toBe('draft')
        ->and(W9Certification::query()->count())->toBe(0)
        ->and(TaxDocumentFixtures::signedFiles())->toBe([]);

    // Reviewed again, the changed draft can be signed.
    $this->postJson("/api/w9-forms/{$form->uuid}/sign", acceptance($form))->assertOk();
})->with([
    'the address' => [['address' => '200 Changed Street']],
    'the number' => [['tin' => '000009999']],
    'backup withholding' => [['backup_withholding' => true]],
]);

it('records who accepted what, from where, and keeps the record as written', function (): void {
    $form = completeDraft(TaxDocumentFixtures::companyPayee());
    $signer = TaxDocumentFixtures::user('SUPER_ADMIN');

    $this->actingAs($signer, 'web')
        ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->withHeader('User-Agent', 'ExampleBrowser/1.0')
        ->postJson("/api/w9-forms/{$form->uuid}/sign", acceptance($form))
        ->assertOk()
        ->assertJsonPath('data.signed_by_name', $signer->name);

    $record = W9Certification::query()->sole();
    $signed = W9Form::query()->findOrFail($form->id);

    expect($record->w9_form_id)->toBe($form->id)
        ->and($record->user_id)->toBe($signer->id)
        ->and($record->signer_name)->toBe($signer->name)
        ->and($record->wording)->toBe(W9CertificationWording::text())
        ->and($record->wording_sha256)->toBe(W9CertificationWording::sha256())
        ->and($record->template_sha256)->toBe(W9Template::APPROVED_SHA256)
        ->and($record->document_sha256)->toBe($signed->signed_copy_sha256)
        ->and($record->ip_address)->toBe('203.0.113.7')
        ->and($record->user_agent)->toBe('ExampleBrowser/1.0')
        ->and($record->item_2_struck)->toBeFalse()
        ->and($record->accepted_at->equalTo($signed->signed_at))->toBeTrue();

    $entry = Activity::query()->where('event', 'w9_certification_accepted')->sole();

    expect($entry->causer_id)->toBe($signer->id)
        ->and($entry->toJson())->toContain($record->uuid)->not->toContain('203.0.113.7')
        ->and(fn () => $record->update(['signer_name' => 'Changed']))->toThrow(DomainException::class)
        ->and(fn () => $record->delete())->toThrow(DomainException::class);
});

it('files a scan signed by the vendor without certifying anything for the person filing it', function (): void {
    $form = completeDraft(TaxPayee::factory()->create());

    $this->actingAs(TaxDocumentFixtures::user('SUPER_ADMIN'), 'web')->post(
        "/api/w9-forms/{$form->uuid}/signed-copy",
        ['file' => UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-1.7'), 'signed_by_name' => 'Vendor Owner', 'signed_on' => '2026-12-01'],
        ['Accept' => 'application/json'],
    )->assertOk();

    expect(W9Certification::query()->count())->toBe(0);
});

it('certifies in the words printed on the form', function (): void {
    preg_match_all('/<div class="c7 t"[^>]*>([^<]*)<\/div>/', app(W9Template::class)->html(), $runs);
    $printed = preg_replace('/\s+/', ' ', implode(' ', $runs[1]));

    foreach (W9CertificationWording::STATEMENTS as $statement) {
        expect($printed)->toContain($statement);
    }
});

it('prints nothing from a copy in the bucket that was edited', function (): void {
    $altered = str_replace('penalties of perjury', 'no penalty at all', app(W9Template::class)->bundled());
    Storage::disk('r2_private')->put(W9Template::STORAGE_KEY, $altered);

    expect(fn () => app(W9Template::class)->html())->toThrow(RuntimeException::class, 'not the approved one');
});

it('prints nothing, and signs nothing, while the bucket has no form', function (): void {
    $form = completeDraft(TaxDocumentFixtures::companyPayee());
    Storage::disk('r2_private')->delete(W9Template::STORAGE_KEY);

    $this->actingAs(TaxDocumentFixtures::user('SUPER_ADMIN'), 'web')
        ->postJson("/api/w9-forms/{$form->uuid}/sign", acceptance($form))
        ->assertServerError();

    expect($form->refresh()->status->value)->toBe('draft')
        ->and(W9Certification::query()->count())->toBe(0)
        ->and(TaxDocumentFixtures::signedFiles())->toBe([]);
});

it('accepts the approved form in the bucket whatever its line endings', function (): void {
    $windows = str_replace("\n", "\r\n", app(W9Template::class)->bundled());
    Storage::disk('r2_private')->put(W9Template::STORAGE_KEY, $windows);

    expect(hash('sha256', app(W9Template::class)->html()))->toBe(W9Template::APPROVED_SHA256);
});

it('does not print an altered form from the repository into the bucket either', function (): void {
    File::shouldReceive('get')->andReturn('<html>altered</html>');

    expect(fn () => app(W9Template::class)->bundled())->toThrow(RuntimeException::class, 'not the approved one');
});
