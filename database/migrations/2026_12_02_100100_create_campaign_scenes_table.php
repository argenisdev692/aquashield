<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_scenes', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid')->unique();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->unsignedSmallInteger('scene_number');
            $table->unsignedSmallInteger('start_time');
            $table->unsignedSmallInteger('end_time');
            $table->unsignedSmallInteger('duration');
            $table->text('voiceover');
            $table->text('visual_description');
            $table->text('image_prompt');
            $table->text('video_prompt');
            $table->string('on_screen_text', 500)->nullable();
            $table->string('transition', 50)->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamps();

            $table->unique(['campaign_id', 'scene_number']);
            $table->index(['campaign_id', 'scene_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_scenes');
    }
};
