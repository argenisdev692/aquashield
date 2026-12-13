<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Tests\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Modules\CompanyData\Models\CompanyData;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Support\W9Template;

/** What more than one test file of this module needs. */
final class TaxDocumentFixtures
{
    /** Puts the approved form where the app reads it from, as production has it. */
    public static function storeTemplate(): void
    {
        Storage::disk('r2_private')->put(W9Template::STORAGE_KEY, app(W9Template::class)->bundled());
    }

    /** @return list<string> what the private bucket holds besides the blank form */
    public static function signedFiles(): array
    {
        return array_values(array_diff(Storage::disk('r2_private')->allFiles(), [W9Template::STORAGE_KEY]));
    }

    /** The one payee that is AquaShield itself, created on first use. */
    public static function companyPayee(): TaxPayee
    {
        $company = CompanyData::query()->first()
            ?? CompanyData::query()->forceCreate(['company_name' => 'Example Co', 'user_id' => User::factory()->create()->id]);

        return TaxPayee::query()->where('kind', PayeeKind::Company)->first()
            ?? TaxPayee::factory()->create(['kind' => PayeeKind::Company, 'company_data_id' => $company->id]);
    }

    /** What a signer who has just opened the draft would send back. */
    public static function reviewed(W9Form $form): string
    {
        return W9Form::query()->findOrFail($form->id)->contentSha256();
    }

    /** A new user holding an already seeded role. */
    public static function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::query()->where('name', $role)->firstOrFail());

        return $user;
    }
}
