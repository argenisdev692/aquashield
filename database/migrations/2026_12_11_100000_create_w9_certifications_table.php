<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who accepted the certification of a signed W-9, and what exactly they accepted.
 * One row per form signed on screen; the form and the signer cannot be removed
 * from under it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('w9_certifications', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('w9_form_id')->unique()->constrained('w9_forms')->restrictOnDelete();
            $table->foreignId('user_id')->index()->constrained('users')->restrictOnDelete();
            $table->string('signer_name');

            // The wording as accepted, and the hashes of the blank and signed forms.
            $table->text('wording');
            $table->char('wording_sha256', 64);
            $table->char('template_sha256', 64);
            $table->char('document_sha256', 64);
            $table->boolean('item_2_struck');

            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->timestamp('accepted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('w9_certifications');
    }
};
