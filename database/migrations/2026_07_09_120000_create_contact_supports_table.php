<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('contact_supports', function (Blueprint $table) {
            $table->id();

            $table->uuid('uuid')->unique();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
            $table->string('phone', 20);
            $table->string('subject', 150);
            $table->text('message');
            $table->boolean('sms_consent')->default(false);

            // TCPA evidence: a boolean alone cannot prove which disclosure was
            // shown, when, or from where. Mirrors the leads table contract.
            $table->timestamp('sms_consent_at')->nullable();
            $table->string('sms_consent_ip', 45)->nullable();
            $table->string('sms_consent_user_agent', 500)->nullable();
            $table->string('sms_consent_source')->nullable();
            $table->string('consent_text_version', 20)->nullable();
            $table->boolean('readed')->default(false);

            // Triage columns for a future operator inbox. Nothing writes them
            // yet: the public intake drops honeypot spam without a row.
            $table->boolean('is_spam')->default(false);
            $table->unsignedSmallInteger('spam_score')->default(0);
            $table->json('spam_reasons')->nullable();

            $table->softDeletes();
            $table->timestamps();

            // Inbox read/unread filter (Prisma idx_contact_supports_readed).
            $table->index('readed', 'idx_contact_supports_readed');
            // Admin inbox spam/ham filter.
            $table->index('is_spam', 'idx_contact_supports_is_spam');
            // Canonical list filter pattern (status via deleted_at + default
            // ordering by created_at).
            $table->index(['deleted_at', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('contact_supports');
    }
};
