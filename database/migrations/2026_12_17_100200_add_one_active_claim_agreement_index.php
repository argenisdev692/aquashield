<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One company agreement per claim. The job that writes it checks first; this
 * holds the rule when two runs of it overlap.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX claim_agreements_one_active ON claim_agreements (claim_id) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX claim_agreements_one_active');
    }
};
