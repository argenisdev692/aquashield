<?php

declare(strict_types=1);

use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\TaxDocuments\Support\W9Template;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2_private');
    // The client's agreement files are not part of the repository.
    config(['seed.document_templates_path' => storage_path('framework/testing/no-agreements')]);
});

it('puts the W-9 form in the private bucket', function (): void {
    $this->seed(CatalogSeeder::class);

    Storage::disk('r2_private')->assertExists(W9Template::STORAGE_KEY);
});

it('seeds every catalogue without users and stays unchanged on a re-run', function (): void {
    $expected = [
        'service_categories' => 14,
        'category_products' => 8,
        'products' => 459,
        'type_damages' => 34,
        'cause_of_losses' => 16,
        'claim_status' => 20,
        'zones' => 39,
        'insurance_companies' => 60,
        'public_companies' => 2,
        'alliance_companies' => 2,
        'mortgage_companies' => 20,
        'email_data' => 1,
    ];

    $this->seed(CatalogSeeder::class);
    $this->seed(CatalogSeeder::class);

    foreach ($expected as $table => $count) {
        expect(DB::table($table)->count())->toBe($count, $table);
    }
});

it('seeds the catalogues alone when there is no private bucket', function (): void {
    config(['filesystems.disks.r2_private.bucket' => null]);

    $this->seed(CatalogSeeder::class);

    expect(DB::table('alliance_companies')->count())->toBe(2)
        ->and(Storage::disk('r2_private')->allFiles())->toBe([]);
});

it('marks a mortgage contact as verified only when it has a source', function (): void {
    $this->seed(CatalogSeeder::class);

    $unsourced = DB::table('mortgage_companies')->whereNull('source_url');

    expect((clone $unsourced)->count())->toBe(4)
        ->and((clone $unsourced)->whereNotNull('phone')->exists())->toBeFalse()
        ->and((clone $unsourced)->whereNotNull('verified_at')->exists())->toBeFalse();
});
