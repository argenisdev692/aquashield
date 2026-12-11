<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per version of a payee's Form W-9 (Rev. March 2024). A signed row is
 * history: a change is a new version. `tin` holds ciphertext only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('w9_forms', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('tax_payee_id')->constrained('tax_payees')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('draft')->index();
            $table->string('form_revision', 7)->default('2024-03');

            // Lines 1 to 4. Line 1 may stay empty until the draft is signed.
            $table->string('name')->nullable();
            $table->string('business_name')->nullable();
            $table->string('tax_classification', 30)->nullable();
            $table->char('llc_classification', 1)->nullable();
            $table->string('other_classification')->nullable();
            $table->boolean('has_foreign_partners')->default(false);
            $table->string('exempt_payee_code', 10)->nullable();
            $table->string('fatca_code', 10)->nullable();

            // Lines 5 to 7 and the optional requester box.
            $table->string('address')->nullable();
            $table->string('address_2')->nullable();
            $table->string('city')->nullable();
            $table->string('state', 2)->nullable();
            $table->string('zip_code', 10)->nullable();
            $table->string('requester_name_address', 500)->nullable();
            $table->string('account_numbers')->nullable();

            // Part I. Text, because the ciphertext is far longer than nine digits.
            $table->string('tin_type', 3)->nullable();
            $table->text('tin')->nullable();

            // Part II.
            $table->boolean('backup_withholding')->default(false);
            $table->string('signed_by_name')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->string('signed_copy_path')->nullable();
            $table->char('signed_copy_sha256', 64)->nullable();

            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tax_payee_id', 'version']);
        });

        // At most one draft being edited and one signed form in force per payee.
        DB::statement("create unique index w9_forms_one_draft on w9_forms (tax_payee_id) where status = 'draft'");
        DB::statement("create unique index w9_forms_one_signed on w9_forms (tax_payee_id) where status = 'signed'");
    }

    public function down(): void
    {
        Schema::dropIfExists('w9_forms');
    }
};
