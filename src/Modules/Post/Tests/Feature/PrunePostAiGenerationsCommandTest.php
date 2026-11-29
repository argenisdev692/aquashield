<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostAiGenerationEloquentModel;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('prunes only terminal AI generations older than the retention window', function (): void {
    $oldCompleted = PostAiGenerationEloquentModel::factory()->completed()->create([
        'finished_at' => now()->subDays(31),
    ]);
    $oldFailed = PostAiGenerationEloquentModel::factory()->failed()->create([
        'finished_at' => now()->subDays(31),
    ]);
    $recentCompleted = PostAiGenerationEloquentModel::factory()->completed()->create([
        'finished_at' => now()->subDays(2),
    ]);
    $active = PostAiGenerationEloquentModel::factory()->create([
        'created_at' => now()->subDays(31),
    ]);

    $this->artisan('posts:prune-ai-generations --days=30')->assertSuccessful();

    $this->assertDatabaseMissing('post_ai_generations', ['uuid' => $oldCompleted->uuid]);
    $this->assertDatabaseMissing('post_ai_generations', ['uuid' => $oldFailed->uuid]);
    $this->assertDatabaseHas('post_ai_generations', ['uuid' => $recentCompleted->uuid]);
    $this->assertDatabaseHas('post_ai_generations', ['uuid' => $active->uuid]);
});
