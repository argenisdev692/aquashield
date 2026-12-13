<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Certification;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Tests\Support\TaxDocumentFixtures;

uses(RefreshDatabase::class);

/** A form drafted, reviewed and certified by three different people. */
function w9WithPeople(User $payee, User $creator, User $verifier, User $signer): W9Certification
{
    $record = TaxPayee::factory()->create(['kind' => PayeeKind::Individual, 'user_id' => $payee->id]);
    $form = W9Form::factory()->for($record, 'payee')->create();
    $form->forceFill(['created_by' => $creator->id, 'verified_by' => $verifier->id])->save();

    return W9Certification::query()->create([
        'w9_form_id' => $form->id,
        'user_id' => $signer->id,
        'signer_name' => $signer->name,
        'wording' => 'Sample wording',
        'wording_sha256' => str_repeat('a', 64),
        'template_sha256' => str_repeat('b', 64),
        'document_sha256' => str_repeat('c', 64),
        'item_2_struck' => false,
        'accepted_at' => now(),
    ]);
}

it('links a user to the tax records on both sides', function (): void {
    [$payee, $creator, $verifier, $signer] = User::factory()->count(4)->create()->all();
    $certification = w9WithPeople($payee, $creator, $verifier, $signer);
    $form = $certification->form()->firstOrFail();

    expect($payee->taxPayee()->firstOrFail()->is($form->payee()->firstOrFail()))->toBeTrue()
        ->and($form->payee()->firstOrFail()->user()->firstOrFail()->is($payee))->toBeTrue()
        ->and($creator->createdW9Forms()->sole()->is($form))->toBeTrue()
        ->and($form->creator()->firstOrFail()->is($creator))->toBeTrue()
        ->and($verifier->verifiedW9Forms()->sole()->is($form))->toBeTrue()
        ->and($form->verifier()->firstOrFail()->is($verifier))->toBeTrue()
        ->and($signer->w9Certifications()->sole()->is($certification))->toBeTrue()
        ->and($certification->signer()->firstOrFail()->is($signer))->toBeTrue()
        ->and($form->certification()->firstOrFail()->is($certification))->toBeTrue();
});

it('links the company to its payee on both sides', function (): void {
    $payee = TaxDocumentFixtures::companyPayee();
    $company = $payee->companyData()->firstOrFail();

    expect($company->taxPayee()->firstOrFail()->is($payee))->toBeTrue();
});

it('still names the people behind a tax record after their accounts are deleted', function (): void {
    [$payee, $creator, $verifier, $signer] = User::factory()->count(4)->create()->all();
    $certification = w9WithPeople($payee, $creator, $verifier, $signer);
    $form = $certification->form()->firstOrFail();

    collect([$payee, $creator, $verifier, $signer])->each->delete();

    expect($form->payee()->firstOrFail()->user()->first()?->id)->toBe($payee->id)
        ->and($form->creator()->first()?->id)->toBe($creator->id)
        ->and($form->verifier()->first()?->id)->toBe($verifier->id)
        ->and($certification->signer()->first()?->id)->toBe($signer->id);
});
