<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `UniqueProjectTypeTitle` compares titles case-insensitively, but the index of
 * `2026_12_06_100000` is exact-match: two simultaneous writes of "Repair" and
 * "repair" could both commit. This index closes that gap in the database.
 *
 * It refuses to run over existing data that would violate it, and names the
 * rows, so a deploy never fails halfway with a bare constraint error. Deleted
 * rows count: they still hold their title. PostgreSQL and SQLite index the
 * expression; other drivers keep the application check alone.
 */
return new class extends Migration
{
    private const string INDEX = 'project_types_category_lower_title_unique';

    public function up(): void
    {
        if (! $this->supportsExpressionIndex()) {
            return;
        }

        $duplicates = DB::table('project_types')
            ->selectRaw('service_category_id, lower(title) as lowered_title, count(*) as total')
            ->groupByRaw('service_category_id, lower(title)')
            ->havingRaw('count(*) > 1')
            ->limit(10)
            ->get();

        if ($duplicates->isNotEmpty()) {
            $found = $duplicates
                ->map(static fn (object $row): string => "category #{$row->service_category_id} \"{$row->lowered_title}\" x{$row->total}")
                ->implode('; ');

            throw new RuntimeException("Rename or delete these project types before migrating (a title is unique per service category, ignoring case): {$found}.");
        }

        DB::statement('create unique index '.self::INDEX.' on project_types (service_category_id, lower(title))');
    }

    public function down(): void
    {
        if ($this->supportsExpressionIndex()) {
            DB::statement('drop index if exists '.self::INDEX);
        }
    }

    private function supportsExpressionIndex(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'sqlite'], true);
    }
};
