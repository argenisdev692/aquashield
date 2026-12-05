<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The name is the natural key; the index also covers the default list order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('claim_status', function (Blueprint $table): void {
            $table->unique('claim_status_name');
        });
    }

    public function down(): void
    {
        Schema::table('claim_status', function (Blueprint $table): void {
            $table->dropUnique(['claim_status_name']);
        });
    }
};
