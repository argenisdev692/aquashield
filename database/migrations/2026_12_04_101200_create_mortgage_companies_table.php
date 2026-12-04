<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mortgage servicers for insurance claim checks (loss draft). The catalogue is
 * national on purpose: a servicer handles the same loan process in every state.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mortgage_companies', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('mortgage_company_name');
            $table->text('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            // Provenance: a null `verified_at` means the contact was never
            // confirmed against the servicer's own site.
            $table->string('source_url', 500)->nullable();
            $table->date('verified_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mortgage_companies');
    }
};
