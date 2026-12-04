<?php

declare(strict_types=1);

namespace Database\Seeders;

use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Seeder;

class TypeDamageSeeder extends Seeder
{
    use SeedsCatalogRows;

    /** @var list<string> */
    private const array TYPES = [
        'Kitchen', 'Bathroom', 'AC', 'Heater', 'Mold', 'Roof Leak', 'Flood', 'Broke Pipe',
        'Internal Pipe', 'Water Heater', 'Roof', 'Overflow', 'Windstorm', 'Water Leak',
        'Unknown', 'Fire Damage', 'Wind Damage', 'Hurricane', 'Water Damage', 'Slab Leak',
        'TARP', 'Hail Storm', 'Shrink Wrap Roof', 'Invoice', 'Retarp', 'Mold Testing',
        'Post-Hurricane', 'Mitigation', 'Mold Testing Clearance', 'Rebuild',
        'Mold Remediation', 'Plumbing', 'Post-Storm', 'Other',
    ];

    public function run(): void
    {
        $rows = [];

        foreach (self::TYPES as $type) {
            $rows[] = ['type_damage_name' => $type, 'severity' => 'low'];
        }

        $this->insertMissing('type_damages', ['type_damage_name'], $rows);
    }
}
