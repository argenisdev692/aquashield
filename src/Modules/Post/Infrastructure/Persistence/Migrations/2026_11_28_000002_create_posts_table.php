<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('post_title', 180);
            $table->string('post_title_slug', 200)->unique();
            $table->longText('post_content');
            $table->text('post_excerpt')->nullable();
            $table->string('post_cover_image')->nullable();
            $table->string('meta_title', 180)->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->string('meta_keywords', 500)->nullable();
            $table->foreignId('category_id')->constrained('blog_categories')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('post_status', ['draft', 'published', 'scheduled'])->default('draft');
            $table->timestampTz('scheduled_at')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->boolean('is_ai_generated')->default(false);
            $table->string('ai_provider', 30)->nullable();
            $table->timestampTz('ai_generated_at')->nullable();
            $table->unsignedSmallInteger('seo_score')->nullable();
            $table->unsignedSmallInteger('eeat_score')->nullable();
            $table->unsignedSmallInteger('human_writing_index')->nullable();
            $table->unsignedSmallInteger('ai_detection_risk')->nullable();
            $table->json('ai_scores')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['post_status', 'published_at', 'id'], 'posts_public_feed_idx');
            $table->index(['category_id', 'post_status', 'published_at'], 'posts_category_feed_idx');
            $table->index(['post_status', 'scheduled_at'], 'posts_scheduled_idx');
            $table->index(['deleted_at', 'created_at'], 'posts_deleted_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
