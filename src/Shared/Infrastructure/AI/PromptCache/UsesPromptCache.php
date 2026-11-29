<?php

declare(strict_types=1);

namespace Shared\Infrastructure\AI\PromptCache;

use Laravel\Ai\Enums\Lab;

trait UsesPromptCache
{
    /**
     * @return array<string, mixed>
     */
    public function providerOptions(Lab|string $provider): array
    {
        if (! config('ai.prompt_cache.enabled', true)) {
            return [];
        }

        $prompt = app(PromptCacheScope::class)->current();

        if ($prompt === null) {
            return [];
        }

        $providerName = $provider instanceof Lab ? $provider->value : $provider;

        if (strtolower($providerName) === Lab::Anthropic->value) {
            $system = [];

            foreach ($prompt->nonEmptyLayers() as $layer) {
                $system[] = [
                    'type' => 'text',
                    'text' => $layer->text,
                    'cache_control' => $layer->longLived
                        ? ['type' => 'ephemeral', 'ttl' => '1h']
                        : ['type' => 'ephemeral'],
                ];
            }

            return ['system' => $system];
        }

        return ['prompt_cache_key' => $prompt->cacheKey];
    }
}
