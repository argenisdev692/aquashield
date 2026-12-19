<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Insurance claims on a property. Replaces the 2024 `claims` table:
 * `claim_status` becomes `claim_status_id`, the date strings become dates,
 * `signature_path_id` (a table that no longer exists) becomes the company
 * profile plus a snapshot of its signature path, and the claimant and the three
 * companies are recorded on the claim.
 *
 * Nothing cascades from a referenced row: the 2024 cascades meant that removing
 * a user or a catalogue entry erased claims.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->restrictOnDelete();
            $table->foreignId('type_damage_id')->constrained('type_damages')->restrictOnDelete();
            $table->foreignId('claim_status_id')->constrained('claim_status')->restrictOnDelete();
            $table->foreignId('user_id_ref_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('insurance_company_id')->nullable()->constrained('insurance_companies')->restrictOnDelete();
            $table->foreignId('public_company_id')->nullable()->constrained('public_companies')->restrictOnDelete();
            $table->foreignId('mortgage_company_id')->nullable()->constrained('mortgage_companies')->restrictOnDelete();
            $table->foreignId('company_data_id')->nullable()->constrained('company_data')->nullOnDelete();
            $table->string('signature_path')->nullable();
            $table->string('claim_number', 100)->nullable();
            $table->string('claim_internal_id', 100);
            $table->string('policy_number', 100);
            $table->date('date_of_loss')->nullable();
            $table->text('description_of_loss')->nullable();
            $table->unsignedSmallInteger('number_of_floors')->nullable();
            $table->date('claim_date')->nullable();
            $table->date('work_date')->nullable();
            $table->text('damage_description')->nullable();
            $table->text('scope_of_work')->nullable();
            $table->boolean('customer_reviewed')->nullable();
            $table->softDeletes();
            $table->timestamps();

            // Deleted claims keep their id, so a restore can never collide, and
            // a double submit of a typed id cannot create the same claim twice.
            $table->unique('claim_internal_id');
            $table->index('claim_number');
            $table->index('policy_number');
            $table->index('date_of_loss');
            $table->index('created_at');
            // PostgreSQL does not index a foreign key on its own.
            $table->index('property_id');
            $table->index('customer_id');
            $table->index('type_damage_id');
            $table->index('claim_status_id');
            $table->index('insurance_company_id');
            $table->index('public_company_id');
            $table->index('mortgage_company_id');
            $table->index(['user_id_ref_by', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('claims');
    }
};
