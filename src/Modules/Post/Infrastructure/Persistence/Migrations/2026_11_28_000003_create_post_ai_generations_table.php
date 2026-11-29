<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_ai_generations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('topic');
            $table->string('angle', 500)->nullable();
            $table->string('key_trend')->nullable();
            $table->string('provider', 30);
            $table->string('model', 100);
            $table->enum('image_mode', ['full', 'base', 'none'])->default('full');
            $table->enum('status', [
                'draft', 'queued', 'researching', 'writing', 'judging',
                'generating_image', 'completed', 'failed',
            ])->default('draft');
            $table->string('stage_message', 500)->nullable();
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedTinyInteger('iteration')->default(0);
            $table->json('result')->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['created_by', 'status', 'created_at'], 'post_ai_owner_status_idx');
            $table->index(['status', 'created_at'], 'post_ai_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_ai_generations');
    }
};
