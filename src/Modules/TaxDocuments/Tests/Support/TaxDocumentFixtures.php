<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Tests\Support;

use App\Models\Role;
use App\Models\User;
use Modules\CompanyData\Models\CompanyData;
use Modules\TaxDocuments\Enums\PayeeKind;
use Modules\TaxDocuments\Models\TaxPayee;

/** What more than one test file of this module needs. */
final class TaxDocumentFixtures
{
    /** The one payee that is AquaShield itself, created on first use. */
    public static function companyPayee(): TaxPayee
    {
        $company = CompanyData::query()->first()
            ?? CompanyData::query()->forceCreate(['company_name' => 'Example Co', 'user_id' => User::factory()->create()->id]);

        return TaxPayee::query()->where('kind', PayeeKind::Company)->first()
            ?? TaxPayee::factory()->create(['kind' => PayeeKind::Company, 'company_data_id' => $company->id]);
    }

    /** A new user holding an already seeded role. */
    public static function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::query()->where('name', $role)->firstOrFail());

        return $user;
    }
}
