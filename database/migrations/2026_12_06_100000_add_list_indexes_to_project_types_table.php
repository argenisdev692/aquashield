<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A title is unique within its service category: the same word ("Repair") may
 * name a type under two categories. The unique index also serves the category
 * filter and its order; the second index serves the default list order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_types', function (Blueprint $table): void {
            $table->unique(['service_category_id', 'title'], 'project_types_category_title_unique');
            $table->index(['deleted_at', 'title'], 'project_types_list_index');
        });
    }

    public function down(): void
    {
        Schema::table('project_types', function (Blueprint $table): void {
            $table->dropUnique('project_types_category_title_unique');
            $table->dropIndex('project_types_list_index');
        });
    }
};
