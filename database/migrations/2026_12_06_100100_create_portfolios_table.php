<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portfolios', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('status', 20)->default('active');
            // Rows are soft deleted, so this only fires on a manual purge: keep the work, lose the label.
            $table->foreignId('project_type_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // PostgreSQL does not index a foreign key by itself: one index serves the
            // project type filter, the other the default list order and the status filter.
            $table->index(['project_type_id', 'deleted_at', 'title'], 'portfolios_project_type_list_index');
            $table->index(['deleted_at', 'status', 'title'], 'portfolios_list_index');
            $table->index(['deleted_at', 'created_at'], 'portfolios_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolios');
    }
};
