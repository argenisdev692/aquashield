<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The published consent version (`contact-sms-v1-2026-12-02`, 25 characters)
 * did not fit varchar(20): PostgreSQL rejected every consenting submission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_supports', function (Blueprint $table): void {
            $table->string('consent_text_version', 64)->nullable()->change();
        });
    }

    /** PostgreSQL refuses this rollback while a longer value is stored. */
    public function down(): void
    {
        Schema::table('contact_supports', function (Blueprint $table): void {
            $table->string('consent_text_version', 20)->nullable()->change();
        });
    }
};
