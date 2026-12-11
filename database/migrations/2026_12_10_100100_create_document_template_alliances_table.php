<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_template_alliances', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('template_name_alliance');
            $table->string('template_description_alliance')->nullable();
            $table->string('template_type_alliance');
            $table->string('template_path_alliance');
            // Alliance companies are soft deleted; a manual purge must not drop their templates.
            $table->foreignId('alliance_company_id')->constrained('alliance_companies')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['deleted_at', 'created_at']);
            $table->index(['deleted_at', 'template_name_alliance']);
            $table->index(['deleted_at', 'template_type_alliance']);
            $table->index(['alliance_company_id', 'deleted_at', 'created_at']);
            $table->index('uploaded_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_template_alliances');
    }
};
