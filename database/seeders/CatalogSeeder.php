<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Reference catalogues and the company's document files. Safe to re-run: every
 * seeder only inserts what is missing.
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

        $this->seedDocuments();
    }

    /**
     * The agreements and the blank W-9 go to the private bucket. An upload cannot
     * be rolled back, so it waits for the outermost commit, and without that
     * bucket there is nowhere to put them.
     */
    private function seedDocuments(): void
    {
        if (blank(config('filesystems.disks.r2_private.bucket'))) {
            $this->command?->warn('Skipped the document templates and the W-9 form: R2_PRIVATE_BUCKET is not set.');

            return;
        }

        DB::afterCommit(function (): void {
            $this->call(DocumentTemplateSeeder::class);
        });
    }
}
