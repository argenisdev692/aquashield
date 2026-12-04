<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Reference catalogues. Safe to re-run: every seeder only inserts what is missing.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->call([
                ServiceCategorySeeder::class,
                CategoryProductSeeder::class,
                ProductSeeder::class,
                TypeDamageSeeder::class,
                CauseOfLossSeeder::class,
                ClaimStatusSeeder::class,
                ZoneSeeder::class,
                InsuranceCompanySeeder::class,
                PublicCompanySeeder::class,
                AllianceCompanySeeder::class,
                MortgageCompanySeeder::class,
                EmailDataSeeder::class,
            ]);
        });
    }
}
