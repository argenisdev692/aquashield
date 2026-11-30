<?php

declare(strict_types=1);

namespace Shared\Infrastructure\AI\PromptCache;

use Laravel\Ai\Enums\Lab;
use Stringable;

trait UsesPromptCache
{
    abstract public function instructions(): Stringable|string;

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

            /*
             * Anthropic's `system` option REPLACES the SDK-provided system
             * prompt. The agent instructions must therefore travel as the
             * first cached block; otherwise the model loses its persona and
             * output contract the moment prompt caching is enabled.
             */
            $instructions = trim((string) $this->instructions());

            if ($instructions !== '') {
                $system[] = [
                    'type' => 'text',
                    'text' => $instructions,
                    'cache_control' => ['type' => 'ephemeral', 'ttl' => '1h'],
                ];
            }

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
