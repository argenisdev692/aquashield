<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who a W-9 belongs to: AquaShield itself, an individual or a vendor. A payee
 * keeps its forms for as long as they must be retained, so nothing it points at
 * can be deleted from under it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_payees', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('kind', 20)->index();
            $table->foreignId('company_data_id')->nullable()->unique()->constrained('company_data')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->restrictOnDelete();
            $table->string('display_name');
            $table->timestamps();
        });

        // The company is one payee, whatever else is added. PostgreSQL and SQLite.
        DB::statement("create unique index tax_payees_one_company on tax_payees (kind) where kind = 'company'");
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_payees');
    }
};
