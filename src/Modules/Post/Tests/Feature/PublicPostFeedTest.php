<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Blog\Models\BlogCategory;
use Modules\Post\Domain\Enums\PostStatus;
use Modules\Post\Domain\Ports\PostPublicFeedCachePort;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostEloquentModel;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->category = BlogCategory::factory()->create();
});

it('returns only published or due scheduled posts in active categories', function (): void {
    $published = PostEloquentModel::factory()->published()->create(['category_id' => $this->category->id]);
    $due = PostEloquentModel::factory()->create([
        'category_id' => $this->category->id,
        'post_status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->subMinute(),
    ]);
    PostEloquentModel::factory()->create(['category_id' => $this->category->id]);
    PostEloquentModel::factory()->scheduled()->create(['category_id' => $this->category->id]);

    $inactive = BlogCategory::factory()->create(['status' => 'suspended']);
    PostEloquentModel::factory()->published()->create(['category_id' => $inactive->id]);

    $deleted = PostEloquentModel::factory()->published()->create(['category_id' => $this->category->id]);
    $deleted->delete();

    $response = $this->getJson('/api/public/posts')->assertOk();
    $uuids = collect($response->json('data'))->pluck('uuid');

    expect($uuids)->toContain($published->uuid, $due->uuid)
        ->and($uuids)->not->toContain($deleted->uuid)
        ->and($response->json('data'))->toHaveCount(2);
});

it('uses the scheduled time as the public date for due scheduled posts', function (): void {
    $published = PostEloquentModel::factory()->published()->create([
        'category_id' => $this->category->id,
        'published_at' => now()->subHour(),
    ]);
    $due = PostEloquentModel::factory()->create([
        'category_id' => $this->category->id,
        'post_status' => PostStatus::Scheduled->value,
        'scheduled_at' => now()->subMinutes(5),
    ]);

    $response = $this->getJson('/api/public/posts')->assertOk();
    $rows = collect($response->json('data'));

    expect($rows->first()['uuid'])->toBe($due->uuid)
        ->and($rows->firstWhere('uuid', $due->uuid)['published_at'])->toBe($due->scheduled_at->toIso8601String())
        ->and($rows->firstWhere('uuid', $published->uuid))->not->toBeNull();
});

it('omits full content from the list and includes it in detail', function (): void {
    $post = PostEloquentModel::factory()->published()->create([
        'category_id' => $this->category->id,
        'post_content' => '<p>Full article body</p>',
    ]);

    $list = $this->getJson('/api/public/posts')->assertOk();
    expect($list->json('data.0.content'))->toBeNull()
        ->and($list->json('data.0.category.uuid'))->toBe($this->category->uuid)
        ->and($list->json('data.0'))->not->toHaveKey('id');

    $this->getJson("/api/public/posts/{$post->post_title_slug}")
        ->assertOk()
        ->assertJsonPath('data.content', '<p>Full article body</p>')
        ->assertJsonPath('data.category.uuid', $this->category->uuid);
});

it('searches published posts by title or excerpt', function (): void {
    $titleMatch = PostEloquentModel::factory()->published()->create([
        'category_id' => $this->category->id,
        'post_title' => 'Water damage documentation',
        'post_excerpt' => 'How to document a loss.',
    ]);
    $excerptMatch = PostEloquentModel::factory()->published()->create([
        'category_id' => $this->category->id,
        'post_title' => 'Mold prevention',
        'post_excerpt' => 'Flood response checklist.',
    ]);
    PostEloquentModel::factory()->published()->create([
        'category_id' => $this->category->id,
        'post_title' => 'Unrelated roofing notes',
        'post_excerpt' => 'Shingles and vents.',
    ]);

    $this->getJson('/api/public/posts?search=damage')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.uuid', $titleMatch->uuid);

    $this->getJson('/api/public/posts?search=flood')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.uuid', $excerptMatch->uuid);
});

it('returns 404 for drafts and missing slugs', function (): void {
    $draft = PostEloquentModel::factory()->create(['category_id' => $this->category->id]);

    $this->getJson("/api/public/posts/{$draft->post_title_slug}")->assertNotFound();
    $this->getJson('/api/public/posts/not-a-real-post')->assertNotFound();
});

it('filters category posts and rejects inactive categories', function (): void {
    $post = PostEloquentModel::factory()->published()->create(['category_id' => $this->category->id]);

    $this->getJson("/api/public/blog-categories/{$this->category->uuid}/posts")
        ->assertOk()
        ->assertJsonPath('data.0.uuid', $post->uuid);

    $inactive = BlogCategory::factory()->create(['status' => 'suspended']);
    $this->getJson("/api/public/blog-categories/{$inactive->uuid}/posts")->assertNotFound();
});

it('caps public pagination', function (): void {
    PostEloquentModel::factory()->count(3)->published()->create(['category_id' => $this->category->id]);

    $this->getJson('/api/public/posts?per_page=1000')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 100);

    $this->getJson('/api/public/posts?page=999999')
        ->assertOk()
        ->assertJsonPath('meta.current_page', 10000);
});

it('rejects an empty sort value with 422 instead of 500', function (): void {
    $this->getJson('/api/public/posts?sort=')->assertStatus(422);
});

it('invalidates a warmed public feed after a post update', function (): void {
    $post = PostEloquentModel::factory()->published()->create([
        'category_id' => $this->category->id,
        'post_title' => 'Before',
    ]);

    $this->getJson('/api/public/posts')->assertJsonPath('data.0.title', 'Before');

    $post->update(['post_title' => 'After']);
    app(PostPublicFeedCachePort::class)->flush();

    $this->getJson('/api/public/posts')->assertJsonPath('data.0.title', 'After');
});
