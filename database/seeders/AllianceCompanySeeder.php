<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;

class AllianceCompanySeeder extends Seeder
{
    use SeedsCatalogRows;

    public function run(): void
    {
        $ownerId = $this->ownerId();

        $this->insertMissing('alliance_companies', ['alliance_company_name'], [
            [
                'alliance_company_name' => 'Claim Pay',
                'phone' => '+18774433007',
                'email' => 'info@claimpay.net',
                'address' => '111 E 17th St #13327 SMB#60762 Austin, TX 78701',
                'website' => 'https://claimpay.net',
                'user_id' => $ownerId,
            ],
            [
                'alliance_company_name' => 'Servxpress Restoration, LLC',
                'phone' => '+18323921147',
                'email' => 'claims@servxpressrestorations.com',
                'address' => '178 N Fry suite 260 Houston, TX 77084',
                'website' => 'https://servxpressrestorations.com/restoration/',
                'user_id' => $ownerId,
            ],
        ]);
    }
}
