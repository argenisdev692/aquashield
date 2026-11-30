<?php

declare(strict_types=1);

namespace Modules\Post\Http\Requests\Concerns;

use Closure;

/**
 * One allowlist for both AI endpoints. A provider is accepted only when it is
 * declared in `ai.post.text_models` (so its model id is pinned in config) and
 * its API key is present. Generation additionally refuses the provider the
 * independent evaluator runs on.
 */
trait ValidatesPostAiProvider
{
    /** @return array<int, mixed> */
    protected function postAiProviderRules(bool $mustDifferFromEvaluator): array
    {
        return [
            'nullable',
            'string',
            function (string $attribute, mixed $value, Closure $fail) use ($mustDifferFromEvaluator): void {
                if (! is_string($value) || $value === '') {
                    return;
                }

                $models = config('ai.post.text_models', []);

                if (! is_array($models) || ! array_key_exists($value, $models)) {
                    $fail('Choose a supported AI provider.');

                    return;
                }

                if (blank(config("ai.providers.{$value}.key"))) {
                    $fail('The selected AI provider is not configured.');

                    return;
                }

                if ($mustDifferFromEvaluator && $value === config('ai.post.evaluation_provider')) {
                    $fail('That provider is reserved for the independent quality review. Choose another one.');
                }
            },
        ];
    }
}
