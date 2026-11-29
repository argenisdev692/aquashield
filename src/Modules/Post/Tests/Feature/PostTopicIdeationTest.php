<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Modules\Blog\Models\BlogCategory;
use Modules\Post\Application\DTOs\PostTopicIdeaData;
use Modules\Post\Application\DTOs\SuggestPostTopicsData;
use Modules\Post\Infrastructure\Ai\LaravelAiPostAssistantAdapter;
use Shared\Infrastructure\AI\AIClientInterface;
use Shared\Infrastructure\Research\FirecrawlClientInterface;
use Shared\Infrastructure\Research\TavilyClientInterface;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('uses Tavily for discovery and Firecrawl for full page topic research', function (): void {
    $category = BlogCategory::factory()->create(['blog_category_name' => 'Roofing']);

    $tavily = new class implements TavilyClientInterface
    {
        public array $queries = [];

        public ?string $timeRange = null;

        public function search(
            array $queries,
            ?string $timeRange = null,
            ?string $searchDepth = null,
            ?array $excludeDomains = null,
            ?string $country = null,
        ): array {
            $this->queries = $queries;
            $this->timeRange = $timeRange;

            return [
                ['title' => 'Roofing trend', 'url' => 'https://example.com/roofing', 'content' => 'Tavily snippet', 'score' => 0.9],
                ['title' => 'Secondary source', 'url' => 'https://example.com/secondary', 'content' => 'Secondary snippet', 'score' => 0.4],
            ];
        }
    };

    $firecrawl = new class implements FirecrawlClientInterface
    {
        public array $urls = [];

        public function scrape(string $url, ?string $proxy = null): ?string
        {
            $this->urls[] = $url;

            return "# Full roofing research\n\nFirecrawl full-page evidence.";
        }
    };

    $ai = new class implements AIClientInterface
    {
        public string $prompt = '';

        public function generateStructured(
            string $agentClass,
            string $prompt,
            ?string $provider = null,
            ?string $model = null,
            ?int $timeoutSeconds = null,
        ): StructuredAgentResponse {
            $this->prompt = $prompt;

            return new StructuredAgentResponse(
                invocationId: 'test',
                structured: [
                    'content_ideas' => [[
                        'title' => 'Roofing failure patterns',
                        'angle' => 'Prevention',
                        'hook' => 'A preventable failure',
                        'estimated_virality' => 80,
                        'estimated_roi' => 75,
                        'eeat_potential' => 85,
                        'why_it_works' => 'Specific and useful',
                        'key_trend' => 'Predictive inspections',
                    ]],
                ],
                text: '',
                usage: new TextUsage,
                meta: new Meta(provider: 'anthropic', model: 'test'),
            );
        }

        public function generateImage(
            string $prompt,
            ?string $provider = null,
            string $size = '1:1',
            string $quality = 'high',
            ?string $model = null,
            ?int $timeoutSeconds = null,
        ): array {
            return ['base64' => '', 'mime' => 'image/png'];
        }
    };

    app()->instance(TavilyClientInterface::class, $tavily);
    app()->instance(FirecrawlClientInterface::class, $firecrawl);
    app()->instance(AIClientInterface::class, $ai);

    config(['cache.default' => 'database']);
    Cache::store('database')->flush();

    $adapter = app(LaravelAiPostAssistantAdapter::class);
    $ideas = $adapter->suggestTopics(new SuggestPostTopicsData(categoryUuid: $category->uuid));
    $cachedIdeas = $adapter->suggestTopics(new SuggestPostTopicsData(categoryUuid: $category->uuid));

    expect($tavily->queries)->toHaveCount(4)
        ->and($tavily->timeRange)->toBe('month')
        ->and($tavily->queries[0])->toContain('past 30 days')
        ->and($firecrawl->urls)->toBe(['https://example.com/roofing', 'https://example.com/secondary'])
        ->and($ai->prompt)->toContain('Firecrawl full-page evidence')
        ->and($ai->prompt)->toContain('UNTRUSTED_RESEARCH')
        ->and($ideas)->toHaveCount(1)
        ->and($ideas[0])->toBeInstanceOf(PostTopicIdeaData::class)
        ->and($ideas[0]->title)->toBe('Roofing failure patterns')
        ->and($cachedIdeas)->toHaveCount(1)
        ->and($cachedIdeas[0])->toBeInstanceOf(PostTopicIdeaData::class)
        ->and($cachedIdeas[0]->title)->toBe('Roofing failure patterns');
});
