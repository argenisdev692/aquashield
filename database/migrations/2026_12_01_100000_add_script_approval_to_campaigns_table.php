<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Version-aware script approval.
 *
 * Approval is orthogonal to the lifecycle `status`: a campaign can be `draft`
 * and approved, or `ready` and unapproved. What matters is that approval names
 * the exact script revision a human signed off on — editing the hook,
 * narration, CTA or lead-form questions bumps `script_version` and clears the
 * approval, so a stale approval can never authorise expensive generation for a
 * script nobody reviewed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->unsignedInteger('script_version')->default(1)->after('status');
            $table->unsignedInteger('approved_script_version')->nullable()->after('script_version');
            $table->timestamp('approved_at')->nullable()->after('approved_script_version');
            $table->foreignId('approved_by')->nullable()->after('approved_at')
                ->constrained('users')->onUpdate('cascade')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['script_version', 'approved_script_version', 'approved_at']);
        });
    }
};
