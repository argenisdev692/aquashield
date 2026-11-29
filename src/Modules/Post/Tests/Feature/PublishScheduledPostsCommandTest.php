<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Blog\Models\BlogCategory;
use Modules\Post\Domain\Enums\PostStatus;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostEloquentModel;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('publishes only scheduled posts whose time is due', function (): void {
    $category = BlogCategory::factory()->create();
    $due = PostEloquentModel::factory()->create([
        'category_id' => $category->id,
        'post_status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->subMinute(),
    ]);
    $future = PostEloquentModel::factory()->scheduled()->create(['category_id' => $category->id]);
    $draft = PostEloquentModel::factory()->create(['category_id' => $category->id]);

    $this->artisan('posts:publish-scheduled')->assertSuccessful();

    $this->assertDatabaseHas('posts', [
        'uuid' => $due->uuid,
        'post_status' => PostStatus::Published->value,
    ]);
    $this->assertDatabaseHas('posts', [
        'uuid' => $future->uuid,
        'post_status' => PostStatus::Scheduled->value,
    ]);
    $this->assertDatabaseHas('posts', [
        'uuid' => $draft->uuid,
        'post_status' => PostStatus::Draft->value,
    ]);
});
