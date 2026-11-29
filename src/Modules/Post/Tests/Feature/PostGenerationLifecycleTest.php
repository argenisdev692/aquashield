<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Blog\Models\BlogCategory;
use Modules\Post\Application\Commands\GeneratePostContentHandler;
use Modules\Post\Application\DTOs\GeneratePostContentData;
use Modules\Post\Application\DTOs\PostContentDraftData;
use Modules\Post\Application\DTOs\SuggestPostTopicsData;
use Modules\Post\Application\Ports\PostAiGenerationRepositoryPort;
use Modules\Post\Application\Ports\PostContentGeneratorPort;
use Modules\Post\Application\Ports\PostTopicIdeatorPort;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Modules\Post\Domain\Enums\PostImageMode;
use Modules\Post\Domain\Exceptions\PostGenerationUnavailableException;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostAiGenerationEloquentModel;
use Modules\Post\Infrastructure\Queue\GeneratePostContentJob;
use Modules\Post\Tests\Support\PostTestFixtures;
use Shared\Domain\Enums\Permission;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = PostTestFixtures::superAdmin();
    $this->data = new GeneratePostContentData(
        topic: 'Water mitigation',
        provider: 'anthropic',
        model: 'claude-sonnet-5-5',
        imageMode: PostImageMode::None,
    );
});

it('rejects unauthenticated forbidden and invalid AI requests', function (): void {
    $this->postJson('/api/posts/ai/generate', [])->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/api/posts/ai/generate', [])->assertForbidden();

    Sanctum::actingAs($this->admin);
    $this->postJson('/api/posts/ai/generate', [])->assertUnprocessable();
});

it('queues a generation and returns a pollable record', function (): void {
    Queue::fake();
    Sanctum::actingAs($this->admin);

    $response = $this->postJson('/api/posts/ai/generate', [
        'topic' => 'Water mitigation',
        'image_mode' => 'none',
    ])->assertAccepted();

    expect($response->json('data.status'))->toBe(PostAiGenerationStatus::Queued->value)
        ->and($response->json('data.provider'))->toBe('anthropic')
        ->and($response->json('data.model'))->toBe('claude-sonnet-5-5');

    Queue::assertPushed(GeneratePostContentJob::class);
    $this->assertDatabaseHas('post_ai_generations', [
        'uuid' => $response->json('data.uuid'),
        'status' => PostAiGenerationStatus::Queued->value,
        'created_by' => $this->admin->id,
    ]);
});

it('accepts a selected topic idea or a freehand topic for generation', function (): void {
    Queue::fake();
    Sanctum::actingAs($this->admin);

    $selected = $this->postJson('/api/posts/ai/generate', [
        'topic' => 'Roofing failure patterns',
        'angle' => 'Prevention',
        'key_trend' => 'Predictive inspections',
        'image_mode' => 'none',
    ])->assertAccepted();

    $this->assertDatabaseHas('post_ai_generations', [
        'uuid' => $selected->json('data.uuid'),
        'topic' => 'Roofing failure patterns',
        'angle' => 'Prevention',
        'key_trend' => 'Predictive inspections',
    ]);

    $freehand = $this->postJson('/api/posts/ai/generate', [
        'topic' => 'How to document water damage correctly',
        'image_mode' => 'none',
    ])->assertAccepted();

    $this->assertDatabaseHas('post_ai_generations', [
        'uuid' => $freehand->json('data.uuid'),
        'topic' => 'How to document water damage correctly',
        'angle' => null,
        'key_trend' => null,
    ]);
});

it('does not let one author poll another authors generation', function (): void {
    $generation = PostAiGenerationEloquentModel::factory()->create(['created_by' => $this->admin->id]);
    $other = User::factory()->create();
    $other->givePermissionTo(Permission::CreatePost->value);
    Sanctum::actingAs($other);

    $this->getJson("/api/posts/ai/generations/{$generation->uuid}")->assertNotFound();
});

it('uses a unique per-generation lock and a per-user overlap guard', function (): void {
    $job = new GeneratePostContentJob('generation-uuid', $this->data, 42);

    $middleware = $job->middleware();

    expect($job)->toBeInstanceOf(ShouldBeUnique::class)
        ->and($job->uniqueId())->toBe('generation-uuid')
        ->and($middleware)->toHaveCount(1)
        ->and($middleware[0])->toBeInstanceOf(WithoutOverlapping::class);
});

it('maps a synchronous topic-provider outage to a stable 503', function (): void {
    $category = BlogCategory::factory()->create();

    app()->instance(PostTopicIdeatorPort::class, new class implements PostTopicIdeatorPort
    {
        public function suggestTopics(SuggestPostTopicsData $data): array
        {
            throw PostGenerationUnavailableException::forService('anthropic');
        }
    });

    Sanctum::actingAs($this->admin);

    $this->postJson('/api/posts/ai/topics', ['category_uuid' => $category->uuid])
        ->assertStatus(503)
        ->assertJsonPath('message', 'AI assistance is temporarily unavailable. Please try again shortly.');
});

it('marks a provider outage as failed with a safe message', function (): void {
    $generation = PostAiGenerationEloquentModel::factory()->create(['created_by' => $this->admin->id]);
    app()->instance(PostContentGeneratorPort::class, new class implements PostContentGeneratorPort
    {
        public function generate(
            ?string $generationUuid,
            GeneratePostContentData $data,
            int $iteration = 1,
            array $previousWeaknesses = [],
        ): PostContentDraftData {
            throw PostGenerationUnavailableException::forService($data->provider);
        }
    });

    $job = new GeneratePostContentJob($generation->uuid, $this->data, $this->admin->id);
    $job->handle(app(GeneratePostContentHandler::class), app(PostAiGenerationRepositoryPort::class));

    Sanctum::actingAs($this->admin);
    $this->getJson("/api/posts/ai/generations/{$generation->uuid}")
        ->assertOk()
        ->assertJsonPath('data.status', PostAiGenerationStatus::Failed->value)
        ->assertJsonPath('data.is_terminal', true);
});
