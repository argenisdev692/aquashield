<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\CompanyData\Models\CompanyData;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2');
    Storage::fake('r2_private');
    config(['filesystems.disks.r2_private.bucket' => 'private-test', 'filesystems.disks.r2.bucket' => 'public-test']);
});

/** A profile whose signature, an older one and a logo sit in the public bucket. */
function publicSignature(): CompanyData
{
    $company = new CompanyData;
    $company->fill(['name' => 'Victor Lara', 'company_name' => 'AquaShield', 'email' => 'info@example.com']);
    $company->user_id = User::factory()->create()->id;
    $company->save();
    $company->signature_path = "company/{$company->uuid}/signature-current.png";
    $company->save();

    foreach (['signature-current.png', 'signature-replaced.png', 'logo-current.webp'] as $name) {
        Storage::disk('r2')->put("company/{$company->uuid}/{$name}", $name);
    }

    return $company;
}

it('moves every signature to the private bucket under the same key', function (): void {
    $company = publicSignature();

    $this->artisan('company-data:secure-signature')->assertSuccessful();
    // A second run finds nothing left to do.
    $this->artisan('company-data:secure-signature')->assertSuccessful();

    expect(Storage::disk('r2')->allFiles())->toBe(["company/{$company->uuid}/logo-current.webp"])
        ->and(Storage::disk('r2_private')->get((string) $company->signature_path))->toBe('signature-current.png')
        ->and(Storage::disk('r2_private')->allFiles())->toHaveCount(2)
        ->and($company->refresh()->signature_path)->toEndWith('signature-current.png');
});

it('changes nothing on a dry run', function (): void {
    publicSignature();

    $this->artisan('company-data:secure-signature --dry-run')->assertSuccessful();

    expect(Storage::disk('r2')->allFiles())->toHaveCount(3)
        ->and(Storage::disk('r2_private')->allFiles())->toBeEmpty();
});
