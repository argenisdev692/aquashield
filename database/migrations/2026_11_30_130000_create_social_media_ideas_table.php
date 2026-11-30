<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_media_ideas', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid')->unique();

            $table->string('niche')->nullable();
            $table->string('title', 500);
            $table->string('angle', 500)->nullable();
            $table->string('hook', 500)->nullable();
            $table->string('key_trend')->nullable();
            $table->string('audience')->nullable();
            $table->string('platform', 20)->nullable();
            $table->string('funnel_stage', 10)->nullable();
            $table->string('business_goal', 20)->nullable();

            // `ai` for suggested topics saved from the wizard, `manual` for
            // ideas the user typed. The source is display metadata; it is never
            // accepted from the request body.
            $table->string('source', 10)->default('manual');

            $table->foreignId('created_by')->nullable()
                ->constrained('users')->onUpdate('cascade')->onDelete('set null');

            $table->timestamps();

            $table->index(['created_by', 'created_at']);
            $table->index(['source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_media_ideas');
    }
};
