<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Modules\Blog\Models\BlogCategory;
use Modules\Post\Application\DTOs\PostTopicIdeaData;
use Modules\Post\Application\DTOs\SuggestPostTopicsData;
use Modules\Post\Application\Ports\PostTopicIdeatorPort;
use Modules\Post\Infrastructure\Queue\GeneratePostContentJob;
use Modules\Post\Tests\Support\PostTestFixtures;
use Shared\Domain\Enums\Permission as PermissionName;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Queue::fake();

    config([
        'ai.post.text_provider' => 'anthropic',
        'ai.post.text_model' => 'claude-test',
        'ai.post.text_models' => [
            'anthropic' => 'claude-test',
            'openai' => 'gpt-test',
            'gemini' => 'gemini-test',
        ],
        'ai.post.evaluation_provider' => 'openai',
        'ai.providers.anthropic.key' => 'anthropic-test-key',
        'ai.providers.openai.key' => 'openai-test-key',
        'ai.providers.gemini.key' => 'gemini-test-key',
    ]);

    $this->admin = PostTestFixtures::superAdmin();
    $this->category = BlogCategory::factory()->create();
});

it('redirects guests and refuses actors without the create permission', function (): void {
    $this->postJson('/posts/ai/generate', [])->assertUnauthorized();
    $this->postJson('/posts/ai/topics', [])->assertUnauthorized();
    $this->getJson('/posts/ai/generations/'.Str::uuid7())->assertUnauthorized();

    $actor = User::factory()->create();

    $this->actingAs($actor)
        ->postJson('/posts/ai/generate', ['topic' => 'Roofing'])
        ->assertForbidden();

    $this->actingAs($actor)
        ->postJson('/posts/ai/topics', ['category_uuid' => $this->category->uuid])
        ->assertForbidden();
});

it('rejects unknown reserved and unconfigured writing providers', function (): void {
    $this->actingAs($this->admin)
        ->postJson('/posts/ai/generate', ['topic' => 'Roofing', 'provider' => 'unknown'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('provider');

    // The evaluator provider keeps the independent review honest.
    $this->actingAs($this->admin)
        ->postJson('/posts/ai/generate', ['topic' => 'Roofing', 'provider' => 'openai'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('provider');

    config(['ai.providers.gemini.key' => null]);

    $this->actingAs($this->admin)
        ->postJson('/posts/ai/generate', ['topic' => 'Roofing', 'provider' => 'gemini'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('provider');
});

it('queues a generation with the selected provider and pinned model', function (): void {
    $response = $this->actingAs($this->admin)
        ->postJson('/posts/ai/generate', [
            'topic' => 'Roofing failure patterns',
            'provider' => 'gemini',
            'image_mode' => 'full',
        ])
        ->assertAccepted();

    expect($response->json('data.provider'))->toBe('gemini')
        ->and($response->json('data.model'))->toBe('gemini-test')
        ->and($response->json('data.image_mode'))->toBe('full');

    Queue::assertPushed(GeneratePostContentJob::class);

    $this->assertDatabaseHas('post_ai_generations', [
        'uuid' => $response->json('data.uuid'),
        'provider' => 'gemini',
        'model' => 'gemini-test',
        'image_mode' => 'full',
        'created_by' => $this->admin->id,
    ]);
});

it('defaults an omitted provider to the configured writer', function (): void {
    $response = $this->actingAs($this->admin)
        ->postJson('/posts/ai/generate', ['topic' => 'Water mitigation', 'image_mode' => 'none'])
        ->assertAccepted();

    expect($response->json('data.provider'))->toBe('anthropic')
        ->and($response->json('data.model'))->toBe('claude-test');
});

it('forwards the selected provider to topic ideation', function (): void {
    $this->mock(PostTopicIdeatorPort::class, function (MockInterface $mock): void {
        $mock->shouldReceive('suggestTopics')
            ->once()
            ->withArgs(fn (SuggestPostTopicsData $data): bool => $data->provider === 'gemini'
                && $data->categoryUuid !== null)
            ->andReturn([
                new PostTopicIdeaData(
                    title: 'Roofing failure patterns',
                    angle: 'Prevention',
                    hook: 'A preventable failure',
                    estimatedVirality: 80,
                    estimatedRoi: 75,
                    eeatPotential: 85,
                    whyItWorks: 'Specific and useful',
                    keyTrend: 'Predictive inspections',
                ),
            ]);
    });

    $this->actingAs($this->admin)
        ->postJson('/posts/ai/topics', [
            'category_uuid' => $this->category->uuid,
            'provider' => 'gemini',
        ])
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Roofing failure patterns');
});

it('returns an owner-scoped generation status and 404 for another user', function (): void {
    $response = $this->actingAs($this->admin)
        ->postJson('/posts/ai/generate', ['topic' => 'Roofing', 'image_mode' => 'none'])
        ->assertAccepted();

    $this->actingAs($this->admin)
        ->getJson('/posts/ai/generations/'.$response->json('data.uuid'))
        ->assertOk()
        ->assertJsonPath('data.uuid', $response->json('data.uuid'));

    $other = User::factory()->create();
    $other->givePermissionTo(Permission::query()->firstOrCreate([
        'name' => PermissionName::CreatePost->value,
        'guard_name' => 'web',
    ]));

    $this->actingAs($other)
        ->getJson('/posts/ai/generations/'.$response->json('data.uuid'))
        ->assertNotFound();
});

it('exposes safe AI options and the create form', function (): void {
    $this->actingAs($this->admin)
        ->get('/posts/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Posts/Create')
            ->has('aiOptions.providers', 3)
            ->where('aiOptions.default_provider', 'anthropic')
            ->where('aiOptions.providers.0.value', 'anthropic')
            ->where('aiOptions.providers.0.configured', true)
            ->where('aiOptions.providers.0.reserved_for_evaluation', false)
            ->where('aiOptions.providers.1.value', 'openai')
            ->where('aiOptions.providers.1.reserved_for_evaluation', true)
            ->where('aiOptions.image_provider', 'openai')
            ->missing('aiOptions.providers.0.key')
        );
});
