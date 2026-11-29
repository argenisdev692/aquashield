<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            // Public/admin title ordering and prefix lookups. The leading-wildcard
            // search still needs a PostgreSQL trigram/FTS index (deployment
            // decision because it requires the pg_trgm extension).
            $table->index('post_title', 'posts_title_idx');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table): void {
            $table->dropIndex('posts_title_idx');
        });
    }
};
