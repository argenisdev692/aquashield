<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // published_at and scheduled_at are both timestampTz; the earlier
        // expression mixed created_at (timestamp without time zone) and was
        // rejected by PostgreSQL as non-immutable. Legacy rows with both
        // columns null still fall back to created_at in the DTO.
        DB::statement('CREATE INDEX posts_public_sort_idx ON posts (COALESCE(published_at, scheduled_at), id)');
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS posts_public_sort_idx');
    }
};
