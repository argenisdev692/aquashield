<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Editable per-platform copy. Only the text and hashtags change; rendered
 * assets and image concepts are preserved by the update handler.
 */
#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class SocialMediaPlatformUpdateData extends Data
{
    /**
     * @param list<string> $hashtags
     * @param list<string> $threadTweets
     */
    public function __construct(
        public string $platform,
        public string $adaptedContent,
        public array $hashtags = [],
        public bool $isThread = false,
        public array $threadTweets = [],
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'platform' => ['required', 'string', 'in:linkedin,twitter,instagram,facebook,tiktok'],
            'adapted_content' => ['required', 'string', 'max:5000'],
            'hashtags' => ['array', 'max:30'],
            'hashtags.*' => ['string', 'max:50'],
            'is_thread' => ['boolean'],
            'thread_tweets' => ['array', 'max:25'],
            'thread_tweets.*' => ['string', 'max:280'],
        ];
    }
}
