<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The name is the carrier's natural key. The index also covers the default list
 * order. Deleted rows keep their name, so a restore can never collide.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insurance_companies', function (Blueprint $table): void {
            $table->unique('insurance_company_name');
        });
    }

    public function down(): void
    {
        Schema::table('insurance_companies', function (Blueprint $table): void {
            $table->dropUnique(['insurance_company_name']);
        });
    }
};
