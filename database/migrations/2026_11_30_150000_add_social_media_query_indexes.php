<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_media_contents', function (Blueprint $table): void {
            // Public feed: WHERE status = published ORDER BY published_at DESC.
            $table->index(['status', 'published_at'], 'smc_status_published_at_index');

            // Scheduler: WHERE status = scheduled AND scheduled_at <= now().
            $table->index(['status', 'scheduled_at'], 'smc_status_scheduled_at_index');

            // Past winners: owner + passed + score ordering.
            $table->index(
                ['created_by', 'all_scores_pass', 'overall_score_avg'],
                'smc_winners_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('social_media_contents', function (Blueprint $table): void {
            $table->dropIndex('smc_status_published_at_index');
            $table->dropIndex('smc_status_scheduled_at_index');
            $table->dropIndex('smc_winners_index');
        });
    }
};
