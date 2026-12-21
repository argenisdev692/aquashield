<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A client that sends the same key again, because it never saw the answer,
 * gets the invoice the first request made instead of a second one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('idempotency_key', 36)->nullable()->after('invoice_number');
            // A key is a person's own: nulls do not collide, so invoices without one are free.
            $table->unique(['created_by', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropUnique(['created_by', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
    }
};
