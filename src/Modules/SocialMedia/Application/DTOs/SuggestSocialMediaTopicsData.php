<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Input for Step 1 (10 viral topics). `niche` is an optional steer — when
 * blank the agent leans entirely on the company profile + Tavily trend
 * research.
 */
#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class SuggestSocialMediaTopicsData extends Data
{
    public function __construct(
        public string $provider,
        public string $language,
        public ?string $niche = null,
        public ?string $audience = null,
        public ?string $businessGoal = null,
        public bool $persist = false,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'provider' => ['required', 'string', 'in:openai,anthropic,gemini'],
            'language' => ['required', 'string', 'in:es,en,pt-PT'],
            'niche' => ['nullable', 'string', 'max:255'],
            'audience' => ['nullable', 'string', 'max:255'],
            'business_goal' => ['nullable', 'string', 'in:awareness,engagement,viral,leads,sales,community'],
            'persist' => ['boolean'],
        ];
    }
}
