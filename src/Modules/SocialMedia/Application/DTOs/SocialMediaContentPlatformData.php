<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One platform's copy as exposed to the editor. Rendered image/voice paths
 * stay out of the edit payload; the update DTO only changes copy.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class SocialMediaContentPlatformData extends Data
{
    /**
     * @param list<string> $hashtags
     * @param list<string> $threadTweets
     */
    public function __construct(
        public string $platform,
        public string $adaptedContent,
        public int $characterCount,
        public array $hashtags,
        public bool $isThread,
        public array $threadTweets,
        public ?string $imageUrl,
        public string $imagePrompt,
    ) {}

    /**
     * @param array<string, mixed> $variation
     */
    public static function fromVariation(string $name, array $variation): self
    {
        return new self(
            platform: (string) ($variation['platform'] ?? $name),
            adaptedContent: (string) ($variation['adapted_content'] ?? ''),
            characterCount: (int) ($variation['character_count'] ?? 0),
            hashtags: array_values(array_map(strval(...), (array) ($variation['hashtags'] ?? []))),
            isThread: (bool) ($variation['is_thread'] ?? false),
            threadTweets: array_values(array_map(strval(...), (array) ($variation['thread_tweets'] ?? []))),
            imageUrl: isset($variation['image_url']) ? (string) $variation['image_url'] : null,
            imagePrompt: (string) ($variation['image_prompt'] ?? ''),
        );
    }
}
