<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('file_assignment_esxes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('file_id')->constrained('files_esxes')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('public_adjuster_id')->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            // Who granted it. Losing that account must not revoke the grant.
            $table->foreignId('assigned_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();

            $table->unique(['file_id', 'public_adjuster_id']);
            $table->index(['public_adjuster_id', 'file_id']);
            $table->index('assigned_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_assignment_esxes');
    }
};
