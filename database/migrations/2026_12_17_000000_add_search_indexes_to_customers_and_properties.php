<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The list search is a substring match (`ILIKE '%word%'`) joined with OR across
 * several columns, which no B-tree serves. A trigram index serves it only when
 * it covers every one of those columns: one unindexed branch of the OR means a
 * full scan. The B-tree on `cell_phone` served no query, so it goes.
 *
 * PostgreSQL only; SQLite has no trigram index. Words shorter than three
 * characters still scan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if ($this->isPostgres()) {
            DB::statement('create extension if not exists pg_trgm');
            DB::statement(
                'create index customers_search_trgm_index on customers using gin ('
                .'first_name gin_trgm_ops, last_name gin_trgm_ops, email gin_trgm_ops, '
                .'occupation gin_trgm_ops, cell_phone gin_trgm_ops, home_phone gin_trgm_ops)',
            );
            DB::statement(
                'create index properties_search_trgm_index on properties using gin ('
                .'address gin_trgm_ops, address_2 gin_trgm_ops, city gin_trgm_ops, '
                .'state gin_trgm_ops, zip_code gin_trgm_ops)',
            );
        }

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropIndex(['cell_phone']);
        });
    }

    /** The extension stays: something else may have come to use it. */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->index('cell_phone');
        });

        if ($this->isPostgres()) {
            DB::statement('drop index if exists customers_search_trgm_index');
            DB::statement('drop index if exists properties_search_trgm_index');
        }
    }

    private function isPostgres(): bool
    {
        return Schema::getConnection()->getDriverName() === 'pgsql';
    }
};
