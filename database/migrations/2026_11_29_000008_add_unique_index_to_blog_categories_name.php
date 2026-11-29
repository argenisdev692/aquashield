<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string INDEX = 'blog_categories_blog_category_name_unique';

    public function up(): void
    {
        $duplicates = DB::table('blog_categories')
            ->select('blog_category_name')
            ->groupBy('blog_category_name')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicates) {
            throw new RuntimeException(
                'Cannot enforce unique blog category names while duplicate names exist. Resolve duplicates before migrating.',
            );
        }

        Schema::table('blog_categories', function (Blueprint $table): void {
            $table->unique('blog_category_name', self::INDEX);
        });
    }

    public function down(): void
    {
        Schema::table('blog_categories', function (Blueprint $table): void {
            $table->dropUnique(self::INDEX);
        });
    }
};
