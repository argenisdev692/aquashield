<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;

/** Public adjuster firms imported from the previous system. */
class PublicCompanySeeder extends Seeder
{
    use SeedsCatalogRows;

    public function run(): void
    {
        $ownerId = $this->ownerId();

        $this->insertMissing('public_companies', ['public_company_name'], [
            [
                'public_company_name' => 'Integrity Claims',
                'address' => null,
                'phone' => '+18002138069',
                'email' => null,
                'website' => 'https://integrityclaimsgroup.com',
                'user_id' => $ownerId,
            ],
            [
                'public_company_name' => 'National Virtual Adjuster',
                'address' => '1117B S 21st Ave, Hollywood, FL 33020',
                'phone' => '+18557001672',
                'email' => 'info@nationalvirtualadjuster.com',
                'website' => 'https://www.nationalvirtualadjuster.com',
                'user_id' => $ownerId,
            ],
        ]);
    }
}
