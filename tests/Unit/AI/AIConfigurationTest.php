<?php

declare(strict_types=1);

use Tests\TestCase;

uses(TestCase::class);

it('publishes the shared prompt cache and Post AI configuration', function (): void {
    expect(config('ai.default_for_evaluation'))->toBeString()
        ->and(config('ai.prompt_cache.enabled'))->toBeBool()
        ->and(config('ai.prompt_cache.log_usage'))->toBeBool()
        ->and(config('ai.post.text_provider'))->toBeString()
        ->and(config('ai.post.text_model'))->toBeString()
        ->and(config('ai.post.evaluation_provider'))->toBeString()
        ->and(config('ai.post.evaluation_model'))->toBeString()
        ->and(config('ai.post.image_provider'))->toBeString()
        ->and(config('ai.post.image_model'))->toBeString()
        ->and(config('ai.post.image_size'))->toBeString()
        ->and(config('ai.post.timeout'))->toBeInt();
});

it('publishes the Tavily service configuration expected by its adapter', function (): void {
    expect(config('services.tavily'))->toHaveKey('api_key')
        ->and(config('services.tavily.url'))->toBeString()
        ->and(config('services.tavily.search_depth'))->toBeString()
        ->and(config('services.tavily.max_results'))->toBeInt()
        ->and(config('services.tavily.timeout'))->toBeInt();
});

it('publishes the Firecrawl service configuration expected by its adapter', function (): void {
    expect(config('services.firecrawl'))->toHaveKey('api_key')
        ->and(config('services.firecrawl.base_url'))->toBeString()
        ->and(config('services.firecrawl.timeout'))->toBeInt()
        ->and(config('services.firecrawl.max_age'))->toBeInt();
});
