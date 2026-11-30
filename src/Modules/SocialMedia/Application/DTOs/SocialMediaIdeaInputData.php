<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class SocialMediaIdeaInputData extends Data
{
    public function __construct(
        public string $title,
        public ?string $niche = null,
        public ?string $angle = null,
        public ?string $hook = null,
        public ?string $keyTrend = null,
        public ?string $audience = null,
        public ?string $platform = null,
        public ?string $funnelStage = null,
        public ?string $businessGoal = null,
    ) {}

    /**
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:500'],
            'niche' => ['nullable', 'string', 'max:255'],
            'angle' => ['nullable', 'string', 'max:500'],
            'hook' => ['nullable', 'string', 'max:500'],
            'key_trend' => ['nullable', 'string', 'max:255'],
            'audience' => ['nullable', 'string', 'max:255'],
            'platform' => ['nullable', 'string', 'in:linkedin,twitter,instagram,facebook,tiktok'],
            'funnel_stage' => ['nullable', 'string', 'in:tofu,mofu,bofu'],
            'business_goal' => ['nullable', 'string', 'in:awareness,engagement,viral,leads,sales,community'],
        ];
    }
}
