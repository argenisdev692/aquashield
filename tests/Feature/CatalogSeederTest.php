<?php

declare(strict_types=1);

use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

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

it('marks a mortgage contact as verified only when it has a source', function (): void {
    $this->seed(CatalogSeeder::class);

    $unsourced = DB::table('mortgage_companies')->whereNull('source_url');

    expect((clone $unsourced)->count())->toBe(4)
        ->and((clone $unsourced)->whereNotNull('phone')->exists())->toBeFalse()
        ->and((clone $unsourced)->whereNotNull('verified_at')->exists())->toBeFalse();
});
