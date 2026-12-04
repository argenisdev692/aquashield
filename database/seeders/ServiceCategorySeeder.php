<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;

class ServiceCategorySeeder extends Seeder
{
    use SeedsCatalogRows;

    /** @var list<string> */
    private const array CATEGORIES = [
        'Roof Repair',
        'New Roof',
        'Storm Damage',
        'Mold Remediation',
        'Mitigation',
        'Tarp',
        'ReTarp',
        'Rebuild',
        'Roof Paint',
        'Tarp Inspection',
        'Repair',
        'Mitigation & Tarp',
        'Roofing & Rebuild',
        'Other',
    ];

    public function run(): void
    {
        $ownerId = $this->ownerId();
        $rows = [];

        foreach (self::CATEGORIES as $category) {
            $rows[] = ['category' => $category, 'user_id' => $ownerId];
        }

        $this->insertMissing('service_categories', ['category'], $rows);
    }
}
