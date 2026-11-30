<?php

declare(strict_types=1);

namespace Shared\Infrastructure\AI;

/**
 * Resolves the ordered list of providers a text generation should try.
 *
 * The caller's preferred provider always goes first; the configured
 * `ai.failover_order` follows, de-duplicated and normalised to lowercase.
 * An empty configuration degrades to OpenAI rather than to an empty attempt
 * list, so a missing env value cannot turn every AI call into a no-op.
 */
final readonly class ProviderFailover
{
    /**
     * @return list<string>
     */
    public function attempts(?string $preferred): array
    {
        $configured = config('ai.failover_order', 'openai,anthropic,gemini');

        $order = is_string($configured)
            ? explode(',', $configured)
            : (array) $configured;

        $order = array_values(array_filter(array_map(
            static fn (mixed $provider): string => strtolower(trim((string) $provider)),
            $order,
        ), static fn (string $provider): bool => $provider !== ''));

        if ($order === []) {
            $order = ['openai'];
        }

        $preferred = $preferred !== null ? strtolower(trim($preferred)) : null;

        if ($preferred !== null && $preferred !== '') {
            array_unshift($order, $preferred);
        }

        return array_values(array_unique($order));
    }
}
