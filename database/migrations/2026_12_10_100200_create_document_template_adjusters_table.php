<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_template_adjusters', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('template_name_adjuster');
            $table->string('template_description_adjuster')->nullable();
            $table->string('template_type_adjuster');
            $table->string('template_path_adjuster');
            // The owner. Users are soft deleted; a manual purge must not drop their templates.
            $table->foreignId('public_adjuster_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['deleted_at', 'created_at']);
            $table->index(['deleted_at', 'template_name_adjuster']);
            $table->index(['deleted_at', 'template_type_adjuster']);
            // Every read of an adjuster starts here.
            $table->index(['public_adjuster_id', 'deleted_at', 'created_at']);
            $table->index('uploaded_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_template_adjusters');
    }
};
