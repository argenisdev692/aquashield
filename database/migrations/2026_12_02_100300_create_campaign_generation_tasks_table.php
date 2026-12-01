<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_generation_tasks', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid')->unique();
            $table->foreignId('campaign_id')->constrained('campaigns')->cascadeOnDelete();
            $table->foreignId('scene_id')->nullable()->constrained('campaign_scenes')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('provider', 30);
            $table->string('provider_task_id', 191)->nullable();
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('idempotency_key', 191)->unique();
            $table->json('request')->nullable();
            $table->string('error_code', 50)->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedInteger('cost_minor')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'type', 'status']);
            $table->index(['provider', 'provider_task_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_generation_tasks');
    }
};
