<?php

declare(strict_types=1);

use Laravel\Ai\Contracts\HasProviderOptions;
use Laravel\Ai\Enums\Lab;
use Shared\Infrastructure\AI\PromptCache\CacheablePrompt;
use Shared\Infrastructure\AI\PromptCache\PromptCacheScope;
use Shared\Infrastructure\AI\PromptCache\PromptLayer;
use Shared\Infrastructure\AI\PromptCache\UsesPromptCache;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    config(['ai.prompt_cache.enabled' => true]);

    $this->scope = app(PromptCacheScope::class);
    $this->scope->clear();

    $this->agent = new class implements HasProviderOptions
    {
        use UsesPromptCache;

        public function instructions(): string
        {
            return 'Agent instructions';
        }
    };

    $this->prompt = new CacheablePrompt(
        layers: [
            PromptLayer::long('Stable instructions'),
            new PromptLayer('   '),
            PromptLayer::short('Changing brief'),
        ],
        tail: 'Changing tail',
        cacheKey: 'post-content:test',
    );
});

afterEach(function (): void {
    $this->scope->clear();
});

it('returns no options without an active prompt cache scope', function (): void {
    expect($this->agent->providerOptions('anthropic'))->toBe([]);
});

it('returns no options when prompt caching is disabled', function (): void {
    config(['ai.prompt_cache.enabled' => false]);
    $this->scope->set($this->prompt);

    expect($this->agent->providerOptions(Lab::Anthropic))->toBe([]);
});

it('builds the instructions and non-empty prompt layers as Anthropic system blocks', function (Lab|string $provider): void {
    $this->scope->set($this->prompt);

    expect($this->agent->providerOptions($provider))->toBe([
        'system' => [
            [
                'type' => 'text',
                'text' => 'Agent instructions',
                'cache_control' => ['type' => 'ephemeral', 'ttl' => '1h'],
            ],
            [
                'type' => 'text',
                'text' => 'Stable instructions',
                'cache_control' => ['type' => 'ephemeral', 'ttl' => '1h'],
            ],
            [
                'type' => 'text',
                'text' => 'Changing brief',
                'cache_control' => ['type' => 'ephemeral'],
            ],
        ],
    ]);
})->with([
    'provider string' => 'Anthropic',
    'provider enum' => Lab::Anthropic,
]);

it('uses the prompt cache key for other providers', function (Lab|string $provider): void {
    $this->scope->set($this->prompt);

    expect($this->agent->providerOptions($provider))->toBe([
        'prompt_cache_key' => 'post-content:test',
    ]);
})->with([
    'OpenAI string' => 'openai',
    'OpenAI enum' => Lab::OpenAI,
    'Gemini enum' => Lab::Gemini,
]);
