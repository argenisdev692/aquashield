<?php

declare(strict_types=1);

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\CompanyData\Models\CompanyData;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\TinType;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Support\W9CertificationWording;
use Modules\TaxDocuments\Support\W9Template;
use Modules\TaxDocuments\Tests\Support\TaxDocumentFixtures;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// Obvious placeholders only.
const W9_TIN = '000004321';

const W9_SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

beforeEach(function (): void {
    Storage::fake('r2_private');
    TaxDocumentFixtures::storeTemplate();
    $this->seed(RolePermissionSeeder::class);
    $this->admin = TaxDocumentFixtures::user('ADMIN');
    // Only this role holds the right to sign for the company by default.
    $this->signer = TaxDocumentFixtures::user('SUPER_ADMIN');
    CompanyData::query()->forceCreate(['company_name' => 'Example Co', 'user_id' => $this->admin->id]);
});

/** @return array<string, mixed> a draft with everything signing needs */
function completeW9(): array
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
    ];
}

/** @param array<string, mixed> $fields */
function draftFor(User $actor, string $kind, array $fields = []): string
{
    $payee = test()->actingAs($actor, 'web')
        ->postJson('/api/tax-payees', $kind === 'company' ? ['kind' => $kind] : ['kind' => $kind, 'display_name' => 'Sample Vendor'])
        ->assertCreated()
        ->json('data.uuid');

    return test()->actingAs($actor, 'web')
        ->postJson("/api/tax-payees/{$payee}/w9-forms", [...completeW9(), ...$fields])
        ->assertCreated()
        ->json('data.uuid');
}

/** @return array<string, mixed> what the screen sends to sign */
function signingPayload(string $uuid, string $signatureImage = W9_SIGNATURE): array
{
    return [
        'draft_sha256' => TaxDocumentFixtures::reviewed(W9Form::query()->where('uuid', $uuid)->firstOrFail()),
        'signature_image' => $signatureImage,
        'certification' => true,
        'certification_sha256' => W9CertificationWording::sha256(),
    ];
}

function signW9(User $actor, string $uuid)
{
    return switchTo($actor)->postJson("/api/w9-forms/{$uuid}/sign", signingPayload($uuid));
}

/** Sanctum remembers the first user of a test, so the guards are dropped first. */
function switchTo(User $user)
{
    app('auth')->forgetGuards();

    return test()->actingAs($user, 'web');
}

it('creates the company once, named from its own record', function (): void {
    $this->actingAs($this->admin, 'web')->postJson('/api/tax-payees', ['kind' => 'company', 'display_name' => 'Ignored'])
        ->assertCreated()
        ->assertJsonPath('data.display_name', 'Example Co');

    $this->postJson('/api/tax-payees', ['kind' => 'company'])->assertUnprocessable()->assertJsonValidationErrors('kind');
    $this->postJson('/api/tax-payees', ['kind' => 'vendor'])->assertUnprocessable()->assertJsonValidationErrors('display_name');
    $this->postJson('/api/tax-payees', ['kind' => 'vendor', 'display_name' => 'V', 'user_uuid' => $this->admin->uuid])
        ->assertJsonValidationErrors('user_uuid');
    $this->getJson('/api/tax-payees?search=exam&kind=company')->assertOk()->assertJsonPath('meta.total', 1);
});

it('returns a draft with the number masked and keeps it when left out', function (): void {
    $uuid = draftFor($this->admin, 'company');

    $response = $this->getJson("/api/w9-forms/{$uuid}")->assertOk()->assertJsonPath('data.masked_tin', '**-***4321');
    expect($response->getContent())->not->toContain(W9_TIN)
        ->and((string) DB::table('w9_forms')->value('tin'))->not->toContain(W9_TIN);

    $this->putJson("/api/w9-forms/{$uuid}", ['business_name' => 'Trade Name', 'tax_classification' => 'c_corporation'])
        ->assertOk()
        ->assertJsonPath('data.masked_tin', '**-***4321')
        ->assertJsonPath('data.llc_classification', null);

    $this->putJson("/api/w9-forms/{$uuid}", ['tin_type' => 'ssn'])->assertJsonValidationErrors('tin');
    $this->putJson("/api/w9-forms/{$uuid}", ['tin_type' => 'ssn', 'tin' => '123'])->assertJsonValidationErrors('tin');
});

it('returns every field under the name it is sent with', function (): void {
    $uuid = draftFor($this->admin, 'company', ['address_2' => 'Suite 5']);

    $this->getJson("/api/w9-forms/{$uuid}")->assertOk()
        ->assertJsonPath('data.address_2', 'Suite 5')
        ->assertJsonMissingPath('data.address2');
});

it('searches for a zero instead of listing everyone', function (): void {
    draftFor($this->admin, 'vendor');

    $this->getJson('/api/tax-payees?search=0')->assertOk()->assertJsonPath('meta.total', 0);
});

it('filters the payees by kind and treats the search term literally', function (): void {
    TaxPayee::factory()->create(['display_name' => 'North_Roof']);
    TaxPayee::factory()->create(['display_name' => 'NorthXRoof']);

    $this->actingAs($this->admin, 'web')->getJson('/api/tax-payees?search=north_&kind=vendor')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.display_name', 'North_Roof');
    $this->getJson('/api/tax-payees?kind=other')->assertJsonValidationErrors('kind');
    $this->getJson('/api/tax-payees?per_page=101')->assertJsonValidationErrors('per_page');
});

it('refuses an LLC code the form does not have', function (): void {
    $uuid = draftFor($this->admin, 'company');

    $this->putJson("/api/w9-forms/{$uuid}", ['llc_classification' => 'X'])->assertJsonValidationErrors('llc_classification');
});

it('allows one draft for each payee', function (): void {
    draftFor($this->admin, 'company');
    $payee = TaxPayee::query()->value('uuid');

    $this->postJson("/api/tax-payees/{$payee}/w9-forms", [])->assertUnprocessable()->assertJsonValidationErrors('payee');
});

it('fills every variable of the official form and no other', function (): void {
    $template = app(W9Template::class);
    preg_match_all('/\$\{([a-z0-9_]+)\}/', $template->html(), $found);
    $form = W9Form::factory()->create([
        'tax_classification' => TaxClassification::Llc,
        'llc_classification' => 'S',
        'tin_type' => TinType::Ssn,
        'tin' => W9_TIN,
    ]);

    $variables = $template->variables($form);

    expect(array_values(array_unique($found[1])))
        ->toEqualCanonicalizing([...array_keys($variables), 'signature_image', 'signature_date'])
        ->and($variables['check_llc'])->toBe('X')
        ->and($variables['check_partnership'])->toBe('')
        ->and(implode('', array_map(static fn (int $box): string => $variables["ssn_{$box}"], range(1, 9))))->toBe(W9_TIN)
        ->and($variables['ein_1'])->toBe('')
        ->and($variables['strike_item_2'])->toBe('');

    $form->fill(['backup_withholding' => true]);

    expect($template->variables($form)['strike_item_2'])->toStartWith('———');
});

it('previews a draft as a PDF that is never cached, and records it', function (): void {
    $uuid = draftFor($this->admin, 'company');

    $response = $this->get("/api/w9-forms/{$uuid}/pdf")->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="w-9-v1-draft.pdf"');

    expect($response->getContent())->toStartWith('%PDF')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(Activity::query()->where('event', 'w9_form_downloaded')->count())->toBe(1)
        ->and(Activity::query()->get()->toJson())->not->toContain(W9_TIN);
});

it('signs a draft, stores it encrypted and hands back the same file', function (): void {
    $uuid = draftFor($this->admin, 'company');

    signW9($this->signer, $uuid)->assertOk()
        ->assertJsonPath('data.status', 'signed')
        ->assertJsonPath('data.has_signed_copy', true);

    $path = (string) W9Form::query()->value('signed_copy_path');
    $stored = (string) Storage::disk('r2_private')->get($path);
    $pdf = $this->get("/api/w9-forms/{$uuid}/pdf")->assertOk()->getContent();

    expect($stored)->not->toContain('%PDF')
        ->and($pdf)->toStartWith('%PDF')
        ->and(hash('sha256', (string) $pdf))->toBe(W9Form::query()->value('signed_copy_sha256'))
        ->and(Activity::query()->where('event', 'w9_form_signed')->count())->toBe(1);

    $this->putJson("/api/w9-forms/{$uuid}", ['name' => 'Changed'])->assertForbidden();
    $this->deleteJson("/api/w9-forms/{$uuid}")->assertForbidden();
    signW9($this->signer, $uuid)->assertForbidden();
});

it('refuses to sign an incomplete draft or without the certification', function (): void {
    $uuid = draftFor($this->admin, 'company', ['name' => null, 'llc_classification' => null]);

    signW9($this->signer, $uuid)->assertUnprocessable()->assertJsonValidationErrors(['name', 'llc_classification']);
    switchTo($this->signer)->postJson("/api/w9-forms/{$uuid}/sign", ['signature_image' => 'data:text/html;base64,AA==', 'signed_by_name' => 'S'])
        ->assertJsonValidationErrors(['signature_image', 'certification', 'certification_sha256', 'draft_sha256', 'signed_by_name']);

    expect(TaxDocumentFixtures::signedFiles())->toBe([]);
});

/** A PNG data URI of one flat colour; `$transparency` runs from 0 (solid) to 127 (clear). */
function flatPng(int $width, int $height, int $shade, int $transparency): string
{
    $image = imagecreatetruecolor($width, $height);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, $shade, $shade, $shade, $transparency));

    ob_start();
    imagepng($image);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

it('refuses a signature that would print as nothing or is too large to decode', function (Closure $signature): void {
    $uuid = draftFor($this->admin, 'company');

    switchTo($this->signer)->postJson("/api/w9-forms/{$uuid}/sign", signingPayload($uuid, $signature()))
        ->assertUnprocessable()->assertJsonValidationErrors('signature_image');

    expect(W9Form::query()->value('status')->value)->toBe('draft')
        ->and(TaxDocumentFixtures::signedFiles())->toBe([]);
})->with([
    'not an image' => [fn (): string => 'data:image/png;base64,AAAA'],
    'untouched transparent pad' => [fn (): string => flatPng(300, 100, 0, 127)],
    'blank white pad' => [fn (): string => flatPng(300, 100, 255, 0)],
    'too wide' => [fn (): string => flatPng(2401, 10, 0, 0)],
]);

it('refuses a scan whose content type is not a PDF', function (): void {
    $uuid = draftFor($this->admin, 'company');

    $this->post(
        "/api/w9-forms/{$uuid}/signed-copy",
        [
            'file' => UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-1.7')->mimeType('text/html'),
            'signed_by_name' => 'Sample Signer',
            'signed_on' => now()->toDateString(),
        ],
        ['Accept' => 'application/json'],
    )->assertJsonValidationErrors('file');
});

it('starts a new version from the signed one and keeps the old one as history', function (): void {
    $first = draftFor($this->admin, 'company');
    signW9($this->signer, $first)->assertOk();
    $payee = TaxPayee::query()->value('uuid');

    $second = $this->postJson("/api/tax-payees/{$payee}/w9-forms", ['address' => '200 New Street'])
        ->assertCreated()
        ->assertJsonPath('data.version', 2)
        ->assertJsonPath('data.name', 'Example Company LLC')
        ->assertJsonPath('data.masked_tin', '**-***4321')
        ->assertJsonPath('data.has_signed_copy', false)
        ->json('data.uuid');

    signW9($this->signer, $second)->assertOk();

    $this->getJson("/api/tax-payees/{$payee}")
        ->assertJsonPath('data.current_form.uuid', $second)
        ->assertJsonPath('data.forms.1.status', 'superseded');
    $this->get("/api/w9-forms/{$first}/pdf")->assertOk();
});

it('accepts a paper-signed scan and only a PDF', function (): void {
    $uuid = draftFor($this->admin, 'company');
    // A scan replaces the company's form in force, so only the signer files it.
    switchTo($this->signer);
    $send = fn (UploadedFile $file) => $this->post(
        "/api/w9-forms/{$uuid}/signed-copy",
        ['file' => $file, 'signed_by_name' => 'Sample Signer', 'signed_on' => now(W9Form::timezone())->toDateString()],
        ['Accept' => 'application/json'],
    );

    $send(UploadedFile::fake()->createWithContent('scan.pdf', '<html>'))->assertJsonValidationErrors('file');
    $send(UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-1.7 scanned'))->assertOk()->assertJsonPath('data.status', 'signed');

    expect($this->get("/api/w9-forms/{$uuid}/pdf")->getContent())->toBe('%PDF-1.7 scanned')
        ->and((string) Storage::disk('r2_private')->get((string) W9Form::query()->value('signed_copy_path')))->not->toContain('scanned');
});

it('keeps the company form from a scan filed by anyone who may not sign for it', function (): void {
    $uuid = draftFor($this->admin, 'company');
    $send = fn () => $this->post(
        "/api/w9-forms/{$uuid}/signed-copy",
        ['file' => UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-1.7'), 'signed_by_name' => 'Anyone', 'signed_on' => now(W9Form::timezone())->toDateString()],
        ['Accept' => 'application/json'],
    );

    switchTo($this->admin);
    $send()->assertForbidden();
    expect(W9Form::query()->firstOrFail()->status->value)->toBe('draft')
        ->and(TaxDocumentFixtures::signedFiles())->toBe([]);

    switchTo($this->signer);
    $send()->assertOk()->assertJsonPath('data.status', 'signed');
});

it('follows the company record when the company is renamed', function (): void {
    draftFor($this->admin, 'company');

    CompanyData::query()->firstOrFail()->update(['company_name' => 'Renamed Co']);

    expect(TaxPayee::query()->where('kind', 'company')->value('display_name'))->toBe('Renamed Co');
});

it('refuses a picture where the form expects text', function (string $field): void {
    $uuid = draftFor($this->admin, 'company');

    $this->putJson("/api/w9-forms/{$uuid}", [$field => W9_SIGNATURE])->assertJsonValidationErrors($field);

    expect(W9Form::query()->value($field))->not->toBe(W9_SIGNATURE);
})->with(['name', 'business_name', 'address', 'requester_name_address', 'account_numbers']);

it('does not rename the company, whose name is its company record', function (): void {
    draftFor($this->admin, 'company');
    $payee = TaxPayee::query()->value('uuid');

    $this->putJson("/api/tax-payees/{$payee}", ['display_name' => 'Another Name'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('display_name');

    expect(TaxPayee::query()->value('display_name'))->toBe('Example Co');
});

it('records which fields of a draft changed, never what they hold', function (): void {
    $uuid = draftFor($this->admin, 'company');
    $updates = fn () => Activity::query()->where('event', 'w9_draft_updated');

    $this->putJson("/api/w9-forms/{$uuid}", ['tin_type' => 'ein', 'tin' => '00-0004321'])->assertOk();
    expect($updates()->count())->toBe(0);

    $this->putJson("/api/w9-forms/{$uuid}", ['tin_type' => 'ein', 'tin' => '00-0008765', 'address' => '200 New Street'])->assertOk();

    expect($updates()->count())->toBe(1)
        ->and($updates()->value('causer_id'))->toBe($this->admin->id)
        ->and($updates()->get()->toJson())->toContain('"tin"')->toContain('"address"')
        ->not->toContain('000008765')->not->toContain('200 New Street');
});

it('renames a payee and records it without the name', function (): void {
    draftFor($this->admin, 'vendor');
    $payee = TaxPayee::query()->value('uuid');

    $this->putJson("/api/tax-payees/{$payee}", ['display_name' => 'Renamed Vendor'])
        ->assertOk()
        ->assertJsonPath('data.display_name', 'Renamed Vendor');
    $this->putJson("/api/tax-payees/{$payee}", ['display_name' => ''])->assertJsonValidationErrors('display_name');

    $renames = Activity::query()->where('event', 'tax_payee_renamed')->get();

    expect($renames)->toHaveCount(1)
        ->and($renames->toJson())->not->toContain('Renamed Vendor');
});

it('closes one record and every write to guests and to roles without the permission', function (string $method, string $path): void {
    $uuid = draftFor($this->admin, 'company');
    $url = strtr($path, ['{payee}' => (string) TaxPayee::query()->value('uuid'), '{form}' => $uuid]);

    switchTo(TaxDocumentFixtures::user('PUBLIC_ADJUSTER'))->json($method, $url)->assertForbidden();

    auth()->guard('web')->logout();
    $this->app['auth']->forgetGuards();
    $this->json($method, $url)->assertUnauthorized();
})->with([
    'show payee' => ['GET', '/api/tax-payees/{payee}'],
    'create payee' => ['POST', '/api/tax-payees'],
    'rename payee' => ['PUT', '/api/tax-payees/{payee}'],
    'new draft' => ['POST', '/api/tax-payees/{payee}/w9-forms'],
    'edit draft' => ['PUT', '/api/w9-forms/{form}'],
    'delete draft' => ['DELETE', '/api/w9-forms/{form}'],
    'read certification' => ['GET', '/api/w9-forms/{form}/certification'],
    'sign' => ['POST', '/api/w9-forms/{form}/sign'],
    'upload signed copy' => ['POST', '/api/w9-forms/{form}/signed-copy'],
]);

it('dates a signature in the company zone, not in UTC', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 02:30:00', 'UTC'));
    $uuid = draftFor($this->admin, 'company');

    signW9($this->signer, $uuid)->assertOk()
        ->assertJsonPath('data.signed_on', '2026-12-11')
        ->assertJsonPath('data.signed_at', '2026-12-12T02:30:00+00:00');
});

it('keeps the date of a scan and refuses one that has not arrived there yet', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 02:30:00', 'UTC'));
    $uuid = draftFor($this->admin, 'company');
    switchTo($this->signer);
    $send = fn (string $date) => $this->post(
        "/api/w9-forms/{$uuid}/signed-copy",
        ['file' => UploadedFile::fake()->createWithContent('scan.pdf', '%PDF-1.7'), 'signed_by_name' => 'Sample Signer', 'signed_on' => $date],
        ['Accept' => 'application/json'],
    );

    $send('2026-12-12')->assertJsonValidationErrors('signed_on');
    $send('2024-02-29')->assertJsonValidationErrors('signed_on');
    $send('2026-12-01')->assertOk()->assertJsonPath('data.signed_on', '2026-12-01');
});

it('lists a payee with its signed form', function (): void {
    signW9($this->signer, draftFor($this->admin, 'company'))->assertOk();

    $this->getJson('/api/tax-payees')->assertOk()->assertJsonPath('data.0.current_form.status', 'signed');
});

it('does not clear the number type while a number is stored', function (): void {
    $uuid = draftFor($this->admin, 'company');

    $this->putJson("/api/w9-forms/{$uuid}", ['tin_type' => null])->assertJsonValidationErrors('tin');
    $this->putJson("/api/w9-forms/{$uuid}", ['tin_type' => null, 'tin' => null])->assertOk()->assertJsonPath('data.masked_tin', null);
});

it('does not link a payee to a deleted user', function (): void {
    $gone = TaxDocumentFixtures::user('PUBLIC_ADJUSTER');
    $gone->delete();

    $this->actingAs($this->admin, 'web')
        ->postJson('/api/tax-payees', ['kind' => 'individual', 'display_name' => 'Sample', 'user_uuid' => $gone->uuid])
        ->assertJsonValidationErrors('user_uuid');
});

it('deletes a draft', function (): void {
    $uuid = draftFor($this->admin, 'vendor');

    $this->deleteJson("/api/w9-forms/{$uuid}")->assertNoContent();

    expect(W9Form::query()->count())->toBe(0);
});

it('keeps a vendor file and its signature from an admin who cannot see numbers', function (): void {
    $uuid = draftFor($this->admin, 'vendor');

    $this->getJson("/api/w9-forms/{$uuid}")->assertOk();
    $this->get("/api/w9-forms/{$uuid}/pdf")->assertForbidden();
    signW9($this->admin, $uuid)->assertForbidden();
    switchTo(TaxDocumentFixtures::user('SUPER_ADMIN'))->get("/api/w9-forms/{$uuid}/pdf")->assertOk();
});

it('is closed to guests and to other roles', function (): void {
    $uuid = draftFor($this->admin, 'company');

    switchTo(TaxDocumentFixtures::user('PUBLIC_ADJUSTER'));
    $this->getJson('/api/tax-payees')->assertForbidden();
    $this->getJson("/api/w9-forms/{$uuid}")->assertForbidden();
    $this->get("/api/w9-forms/{$uuid}/pdf")->assertForbidden();

    auth()->guard('web')->logout();
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/w9-forms/{$uuid}")->assertUnauthorized();
});
