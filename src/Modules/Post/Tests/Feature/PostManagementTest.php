<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Blog\Models\BlogCategory;
use Modules\Post\Application\DTOs\GeneratedPostContentData;
use Modules\Post\Domain\Enums\PostImageMode;
use Modules\Post\Domain\Enums\PostStatus;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostAiGenerationEloquentModel;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostEloquentModel;
use Modules\Post\Tests\Support\PostTestFixtures;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = PostTestFixtures::superAdmin();
    $this->category = BlogCategory::factory()->create();
});

it('rejects unauthenticated post API requests', function (): void {
    $this->getJson('/api/posts')->assertUnauthorized();
    $this->postJson('/api/posts', [])->assertUnauthorized();
});

it('forbids a user without post permissions', function (): void {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/posts')->assertForbidden();
    $this->postJson('/api/posts', [])->assertForbidden();
});

it('validates post input before persistence', function (): void {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/posts', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title', 'content', 'category_uuid', 'status']);
});

it('rejects empty filter and optional boolean values with 422 instead of 500', function (): void {
    Sanctum::actingAs($this->admin);

    $this->getJson('/api/posts?sort_field=')->assertStatus(422);
    $this->getJson('/api/posts?sort_order=')->assertStatus(422);

    $this->postJson('/api/posts', [
        'title' => 'Empty optional value',
        'content' => '<p>Body</p>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
        'remove_cover' => '',
    ])->assertStatus(422)->assertJsonValidationErrors('remove_cover');
});

it('omits the full body from the admin list and includes it in detail', function (): void {
    Sanctum::actingAs($this->admin);
    $post = PostEloquentModel::factory()->create([
        'category_id' => $this->category->id,
        'post_content' => '<p>Full article body</p>',
    ]);

    $this->getJson('/api/posts')
        ->assertOk()
        ->assertJsonMissingPath('data.0.content')
        ->assertJsonPath('data.0.uuid', $post->uuid);

    $this->getJson("/api/posts/{$post->uuid}")
        ->assertOk()
        ->assertJsonPath('data.content', '<p>Full article body</p>');
});

it('stores a validated cover before creating the post', function (): void {
    Sanctum::actingAs($this->admin);
    Storage::fake('r2');

    $response = $this->post('/api/posts', [
        'title' => 'Covered Post',
        'content' => '<p>Body</p>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
        'cover_image' => UploadedFile::fake()->image('cover.jpg', 1600, 900),
    ], ['Accept' => 'application/json'])->assertCreated();

    $path = PostEloquentModel::query()->where('uuid', $response->json('data.uuid'))->value('post_cover_image');

    expect($path)->toBeString()->toStartWith('posts/');
    Storage::disk('r2')->assertExists($path);
});

it('replaces a cover through the update path', function (): void {
    Sanctum::actingAs($this->admin);
    Storage::fake('r2');
    $post = PostEloquentModel::factory()->create(['category_id' => $this->category->id]);

    $this->put("/api/posts/{$post->uuid}", [
        'title' => $post->post_title,
        'content' => '<p>Body</p>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
        'cover_image' => UploadedFile::fake()->image('replacement.jpg', 1600, 900),
    ], ['Accept' => 'application/json'])->assertOk();

    $path = $post->refresh()->post_cover_image;

    expect($path)->toBeString()->toStartWith('posts/'.$post->uuid.'/cover.webp');
    Storage::disk('r2')->assertExists($path);
});

it('rejects removing and replacing a cover in one update', function (): void {
    Sanctum::actingAs($this->admin);
    $post = PostEloquentModel::factory()->create(['category_id' => $this->category->id]);

    $this->put("/api/posts/{$post->uuid}", [
        'title' => $post->post_title,
        'content' => '<p>Body</p>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
        'remove_cover' => true,
        'cover_image' => UploadedFile::fake()->image('cover.jpg', 1600, 900),
    ], ['Accept' => 'application/json'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'A cover image cannot be removed and replaced in the same request.');
});

it('creates a draft and derives unique slugs on the server', function (): void {
    Sanctum::actingAs($this->admin);
    $payload = [
        'title' => 'Water Damage Recovery',
        'content' => '<p>Safe content</p>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
    ];

    $first = $this->postJson('/api/posts', $payload)->assertCreated()->json('data');
    $second = $this->postJson('/api/posts', $payload)->assertCreated()->json('data');

    expect($first['slug'])->toBe('water-damage-recovery')
        ->and($second['slug'])->toBe('water-damage-recovery-2')
        ->and($first)->not->toHaveKey('id')
        ->and($first['category']['uuid'])->toBe($this->category->uuid);
});

it('keeps admin post reads working when the category is soft deleted', function (): void {
    Sanctum::actingAs($this->admin);
    $post = PostEloquentModel::factory()->published()->create(['category_id' => $this->category->id]);
    $this->category->delete();

    $this->getJson('/api/posts')
        ->assertOk()
        ->assertJsonPath('data.0.category.uuid', $this->category->uuid);

    $this->getJson("/api/posts/{$post->uuid}")
        ->assertOk()
        ->assertJsonPath('data.category.uuid', $this->category->uuid);
});

it('rejects a soft deleted category', function (): void {
    Sanctum::actingAs($this->admin);
    $category = BlogCategory::factory()->create();
    $category->delete();

    $this->postJson('/api/posts', [
        'title' => 'Invalid category',
        'content' => '<p>Body</p>',
        'category_uuid' => $category->uuid,
        'status' => 'draft',
    ])->assertUnprocessable()->assertJsonValidationErrors('category_uuid');
});

it('sanitizes manually supplied HTML', function (): void {
    Sanctum::actingAs($this->admin);

    $response = $this->postJson('/api/posts', [
        'title' => 'Sanitized',
        'content' => '<div><script>alert(1)</script><p>Safe</p></div>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
    ])->assertCreated();

    expect($response->json('data.content'))->not->toContain('<script')
        ->and($response->json('data.content'))->toContain('<p>Safe</p>');
});

it('rejects content that sanitizes to an empty body', function (): void {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/posts', [
        'title' => 'Empty after sanitization',
        'content' => '<textarea></textarea>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
    ])->assertUnprocessable()->assertJsonPath('message', 'Post content must contain readable text.');

    $post = PostEloquentModel::factory()->create([
        'category_id' => $this->category->id,
        'post_content' => '<p>Original body</p>',
    ]);

    $this->putJson("/api/posts/{$post->uuid}", [
        'title' => $post->post_title,
        'content' => '<plaintext>not readable markup',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
    ])->assertUnprocessable()->assertJsonPath('message', 'Post content must contain readable text.');

    expect($post->refresh()->post_content)->toBe('<p>Original body</p>');
});

it('rejects an arbitrary cover object key', function (): void {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/posts', [
        'title' => 'Unsafe cover',
        'content' => '<p>Body</p>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
        'cover_image_path' => 'company/private/logo.webp',
    ])->assertUnprocessable();
});

it('lets a reviewer drop the generated cover while keeping the AI metadata', function (): void {
    Sanctum::actingAs($this->admin);

    $result = new GeneratedPostContentData(
        title: 'Generated title',
        content: '<p>Generated body</p>',
        excerpt: 'Generated excerpt',
        metaTitle: 'Generated SEO title',
        metaDescription: 'Generated SEO description',
        metaKeywords: 'water, mitigation',
        imageMode: PostImageMode::Full,
        coverImagePath: 'posts/ai/generation/cover.webp',
        coverImageUrl: 'https://example.com/cover.webp',
        imagePrompts: ['background' => 'background', 'content' => 'content'],
        provider: 'anthropic',
        seoScore: 90,
        eeatScore: 88,
        viralityScore: 70,
        roiScore: 75,
        humanWritingIndex: 85,
        aiDetectionRisk: 12,
        allScoresPass: true,
        iterationsRequired: 2,
        qualityWarning: false,
        qualityWarningMessage: null,
        overallScoreAvg: 82,
        scores: ['seo_score' => 90],
        eeatAnalysis: [
            'experience_signals' => [],
            'expertise_signals' => [],
            'authoritativeness_signals' => [],
            'trustworthiness_signals' => [],
        ],
        optimizationSuggestions: [],
        seoAnalysis: ['primary_keyword' => 'water', 'lsi_keywords' => []],
        evaluatorProvider: 'openai',
    );

    $generation = PostAiGenerationEloquentModel::factory()->completed()->create([
        'created_by' => $this->admin->id,
        'result' => $result->toArray(),
    ]);

    $response = $this->postJson('/api/posts', [
        'title' => 'Generated title',
        'content' => '<p>Generated body</p>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
        'generation_uuid' => $generation->uuid,
        'remove_cover' => true,
    ])->assertCreated();

    expect($response->json('data.cover_image_url'))->toBeNull()
        ->and($response->json('data.is_ai_generated'))->toBeTrue()
        ->and($response->json('data.ai_provider'))->toBe('anthropic');
});

it('lists trashed posts through an explicit filter and rejects suspended as a post status', function (): void {
    Sanctum::actingAs($this->admin);
    $post = PostEloquentModel::factory()->create(['category_id' => $this->category->id]);
    $post->delete();

    $this->getJson('/api/posts?trashed=1')
        ->assertOk()
        ->assertJsonPath('data.0.uuid', $post->uuid)
        ->assertJsonPath('data.0.is_deleted', true);

    $this->getJson('/api/posts?status=suspended')->assertStatus(422);
});

it('does not update a soft-deleted post', function (): void {
    Sanctum::actingAs($this->admin);
    $post = PostEloquentModel::factory()->create([
        'category_id' => $this->category->id,
        'post_content' => '<p>Before delete</p>',
    ]);
    $post->delete();

    $this->putJson("/api/posts/{$post->uuid}", [
        'title' => 'Changed while deleted',
        'content' => '<p>Changed while deleted</p>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
    ])->assertNotFound();

    $this->assertSoftDeleted('posts', ['uuid' => $post->uuid]);
    $this->assertDatabaseHas('posts', [
        'uuid' => $post->uuid,
        'post_title' => $post->post_title,
    ]);
});

it('soft deletes restores and bulk restores posts', function (): void {
    Sanctum::actingAs($this->admin);
    $post = PostEloquentModel::factory()->create([
        'category_id' => $this->category->id,
    ]);

    $this->deleteJson("/api/posts/{$post->uuid}")->assertOk();
    $this->assertSoftDeleted('posts', ['uuid' => $post->uuid]);

    $this->postJson("/api/posts/{$post->uuid}/restore")->assertOk();
    $this->assertNotSoftDeleted('posts', ['uuid' => $post->uuid]);

    $this->postJson('/api/posts/bulk-delete', ['uuids' => [$post->uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/posts/bulk-restore', ['uuids' => [$post->uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('clears the publication timestamp when a published post is moved back to draft', function (): void {
    Sanctum::actingAs($this->admin);
    $post = PostEloquentModel::factory()->published()->create([
        'category_id' => $this->category->id,
    ]);

    $this->putJson("/api/posts/{$post->uuid}", [
        'title' => $post->post_title,
        'content' => '<p>Back to draft</p>',
        'category_uuid' => $this->category->uuid,
        'status' => 'draft',
    ])->assertOk();

    $this->assertDatabaseHas('posts', [
        'uuid' => $post->uuid,
        'post_status' => 'draft',
        'published_at' => null,
    ]);
});

it('keeps publication timestamps stable when a published post is edited', function (): void {
    Sanctum::actingAs($this->admin);
    $post = PostEloquentModel::factory()->published()->create([
        'category_id' => $this->category->id,
    ]);

    $this->putJson("/api/posts/{$post->uuid}", [
        'title' => $post->post_title,
        'content' => '<p>Updated</p>',
        'category_uuid' => $this->category->uuid,
        'status' => 'published',
    ])->assertOk();

    $this->assertDatabaseHas('posts', [
        'uuid' => $post->uuid,
        'post_status' => PostStatus::Published->value,
        'published_at' => $post->published_at->format('Y-m-d H:i:s'),
    ]);
});
