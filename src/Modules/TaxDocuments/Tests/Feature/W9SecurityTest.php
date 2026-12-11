<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\CompanyData\Models\CompanyData;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Enums\TinType;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Tests\Support\TaxDocumentFixtures;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

// Obvious placeholder, never a real or realistic number.
const FAKE_TIN = '000001234';

function w9CompanyPayee(): TaxPayee
{
    $company = CompanyData::query()->first() ?? CompanyData::query()->forceCreate(['company_name' => 'Example Co', 'user_id' => User::factory()->create()->id]);

    return TaxPayee::factory()->create(['kind' => PayeeKind::Company, 'company_data_id' => $company->id]);
}

it('stores the number as ciphertext and never serialises or audits it', function (): void {
    $form = W9Form::factory()->create(['tin_type' => TinType::Ssn, 'tin' => FAKE_TIN]);

    $stored = (string) DB::table('w9_forms')->where('id', $form->id)->value('tin');

    expect($stored)->not->toContain(FAKE_TIN)
        ->and(strlen($stored))->toBeGreaterThan(100)
        ->and($form->fresh()->tin)->toBe(FAKE_TIN)
        ->and($form->fresh()->toJson())->not->toContain(FAKE_TIN)->not->toContain('"tin"')
        ->and(Activity::query()->where('log_name', 'tax-documents')->count())->toBeGreaterThan(0)
        ->and(Activity::query()->get()->toJson())->not->toContain(FAKE_TIN)->not->toContain($stored);
});

it('masks both kinds of number', function (TinType $type, string $masked): void {
    expect(W9Form::factory()->create(['tin_type' => $type, 'tin' => FAKE_TIN])->maskedTin())->toBe($masked);
})->with([
    'ssn' => [TinType::Ssn, '***-**-1234'],
    'ein' => [TinType::Ein, '**-***1234'],
]);

it('refuses a number that is not nine digits or has no type', function (array $attributes): void {
    expect(fn () => W9Form::factory()->create($attributes))
        ->toThrow(DomainException::class, 'A taxpayer number is nine digits and needs its type.');
})->with([
    'short' => [['tin' => '1234']],
    'formatted' => [['tin' => '00-0001234']],
    'no type' => [['tin_type' => null, 'tin' => FAKE_TIN]],
]);

it('keeps status and signature out of mass assignment', function (string $column): void {
    expect(fn () => new W9Form([$column => 'anything']))->toThrow(MassAssignmentException::class);
})->with(['status', 'version', 'tax_payee_id', 'signed_at', 'signed_copy_path', 'verified_at']);

it('links each payee to what its kind says', function (): void {
    expect(fn () => TaxPayee::factory()->create(['kind' => PayeeKind::Company]))->toThrow(DomainException::class)
        ->and(fn () => TaxPayee::factory()->create(['user_id' => User::factory()->create()->id]))->toThrow(DomainException::class);

    w9CompanyPayee();

    expect(fn () => w9CompanyPayee())->toThrow(UniqueConstraintViolationException::class);
});

it('keeps one draft and one signed form for each payee, apart from the others', function (): void {
    $company = w9CompanyPayee();
    $vendor = TaxPayee::factory()->create();

    foreach ([$company, $vendor, TaxPayee::factory()->create()] as $payee) {
        W9Form::factory()->for($payee, 'payee')->signed()->create();
        W9Form::factory()->for($payee, 'payee')->create(['version' => 2]);
    }

    // Each refused insert in its own savepoint: PostgreSQL aborts the transaction otherwise.
    $refused = static fn (Closure $insert): Closure => static fn () => DB::transaction($insert);

    expect(W9Form::query()->count())->toBe(6)
        ->and($company->currentForm?->version)->toBe(1)
        ->and($refused(static fn () => W9Form::factory()->for($vendor, 'payee')->create(['version' => 3])))
        ->toThrow(UniqueConstraintViolationException::class)
        ->and($refused(static fn () => W9Form::factory()->for($vendor, 'payee')->signed()->create(['version' => 4])))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('freezes a signed form and keeps it as history', function (): void {
    $form = W9Form::factory()->signed()->create();

    expect(fn () => $form->update(['name' => 'Changed']))->toThrow(DomainException::class)
        ->and(fn () => $form->refresh()->delete())->toThrow(DomainException::class)
        ->and(fn () => $form->refresh()->forceFill(['status' => W9Status::Draft])->save())->toThrow(DomainException::class);

    $form->refresh()->forceFill(['status' => W9Status::Superseded, 'superseded_at' => now()])->save();

    expect($form->refresh()->status)->toBe(W9Status::Superseded)
        ->and(fn () => $form->update(['tin' => '000000001']))->toThrow(DomainException::class);
});

it('does not let a payee with forms be deleted', function (): void {
    $form = W9Form::factory()->create();

    expect(fn () => $form->payee->delete())->toThrow(QueryException::class);
});

it('lets only the signer file a scan for the company, and anyone allowed for a vendor', function (): void {
    $this->seed(RolePermissionSeeder::class);
    $companyDraft = W9Form::factory()->for(w9CompanyPayee(), 'payee')->create();
    $vendorDraft = W9Form::factory()->create();

    $admin = TaxDocumentFixtures::user('ADMIN');
    $superAdmin = TaxDocumentFixtures::user('SUPER_ADMIN');
    $may = static fn (User $user, W9Form $form): bool => Gate::forUser($user)->allows('fileSignedCopy', $form);

    expect($may($admin, $companyDraft))->toBeFalse()
        ->and($may($superAdmin, $companyDraft))->toBeTrue()
        // ADMIN cannot take a vendor's file, so it cannot file one either.
        ->and($may($admin, $vendorDraft))->toBeFalse()
        ->and($may($superAdmin, $vendorDraft))->toBeTrue();
});

it('separates seeing a record, taking its file and seeing the number', function (): void {
    $this->seed(RolePermissionSeeder::class);
    $companyForm = W9Form::factory()->for(w9CompanyPayee(), 'payee')->signed()->create();
    $vendorForm = W9Form::factory()->signed()->create();

    $admin = TaxDocumentFixtures::user('ADMIN');
    $superAdmin = TaxDocumentFixtures::user('SUPER_ADMIN');
    $adjuster = TaxDocumentFixtures::user('PUBLIC_ADJUSTER');
    $may = static fn (User $user, string $ability, W9Form $form): bool => Gate::forUser($user)->allows($ability, $form);

    expect($may($admin, 'view', $vendorForm))->toBeTrue()
        ->and($may($admin, 'download', $companyForm))->toBeTrue()
        ->and($may($admin, 'download', $vendorForm))->toBeFalse()
        ->and($may($admin, 'viewTaxId', $companyForm))->toBeFalse()
        ->and($may($admin, 'update', $companyForm))->toBeFalse()
        ->and($may($superAdmin, 'download', $vendorForm))->toBeTrue()
        ->and($may($superAdmin, 'viewTaxId', $vendorForm))->toBeTrue()
        ->and($may($adjuster, 'view', $companyForm))->toBeFalse()
        ->and($may($adjuster, 'download', $companyForm))->toBeFalse();
});
