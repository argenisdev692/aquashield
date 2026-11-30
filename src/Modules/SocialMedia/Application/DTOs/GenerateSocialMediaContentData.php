<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Modules\SocialMedia\Domain\Enums\SocialMediaImageMode;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Input for Step 2 (quality-loop content generation). One instance is reused
 * across every iteration of the quality loop; only the previous-scores/
 * weaknesses feedback (passed separately to the port) changes between
 * iterations.
 *
 * `imageMode` decides how much artwork is actually rendered against the theme
 * palette — `full` (composite cover + 5 platform graphics), `base` (palette
 * background plates only, to composite elsewhere) or `none` (prompts only, no
 * billed image call). It defaults to `full` so an omitted field keeps the
 * previous behaviour.
 */
#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class GenerateSocialMediaContentData extends Data
{
    public function __construct(
        public string $topic,
        public string $provider,
        public string $language,
        public string $businessGoal,
        public string $brandVoice,
        public string $funnelStage,
        public ?string $angle = null,
        public ?string $hook = null,
        public ?string $keyTrend = null,
        public ?string $niche = null,
        public ?string $audience = null,
        public SocialMediaImageMode $imageMode = SocialMediaImageMode::Full,
        public bool $generateVoiceover = true,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'topic' => ['required', 'string', 'max:255'],
            'provider' => ['required', 'string', 'in:openai,anthropic,gemini'],
            'language' => ['required', 'string', 'in:es,en,pt-PT'],
            'business_goal' => ['required', 'string', 'in:awareness,engagement,viral,leads,sales,community'],
            'brand_voice' => ['required', 'string', 'in:professional,conversational,trendy,inspirational,humorous'],
            'funnel_stage' => ['required', 'string', 'in:tofu,mofu,bofu'],
            'angle' => ['nullable', 'string', 'max:500'],
            'hook' => ['nullable', 'string', 'max:500'],
            'key_trend' => ['nullable', 'string', 'max:255'],
            'niche' => ['nullable', 'string', 'max:255'],
            'audience' => ['nullable', 'string', 'max:255'],
            'image_mode' => ['nullable', 'string', 'in:full,base,none'],
            'generate_voiceover' => ['boolean'],
        ];
    }
}
