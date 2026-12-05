<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL does not index a foreign key by itself. One index serves the
 * category filter and the join, the other the default list order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->index(['product_category_id', 'deleted_at', 'product_name'], 'products_category_list_index');
            $table->index(['deleted_at', 'product_name'], 'products_list_index');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('products_category_list_index');
            $table->dropIndex('products_list_index');
        });
    }
};
