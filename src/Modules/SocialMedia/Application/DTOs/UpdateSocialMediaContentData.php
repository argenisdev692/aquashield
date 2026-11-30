<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Human review/edit pass over an AI-generated package (content is always
 * AI-born in v1 — there is no manual "create" form, only generate → review →
 * publish). Per-platform copy is edited by re-running generation, not by hand
 * here; this DTO covers the master fields + lifecycle the review screen
 * actually exposes.
 */
#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class UpdateSocialMediaContentData extends Data
{
    /**
     * @param list<string> $hashtags
     * @param list<SocialMediaPlatformUpdateData>|null $platforms
     */
    public function __construct(
        public string $headline,
        public string $body,
        public string $callToAction,
        public array $hashtags,
        public string $status,
        public ?string $scheduledAt = null,
        public ?array $platforms = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'headline' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
            'call_to_action' => ['required', 'string', 'max:500'],
            'hashtags' => ['array', 'max:20'],
            'hashtags.*' => ['string', 'max:50'],
            'status' => ['required', 'string', 'in:draft,ready,needs_review,published,scheduled'],
            'scheduled_at' => ['nullable', 'date', 'after:now', 'required_if:status,scheduled'],
            'platforms' => ['nullable', 'array'],
            'platforms.*.platform' => ['required', 'string', 'in:linkedin,twitter,instagram,facebook,tiktok'],
            'platforms.*.adapted_content' => ['required', 'string', 'max:5000'],
            'platforms.*.hashtags' => ['array', 'max:30'],
            'platforms.*.hashtags.*' => ['string', 'max:50'],
            'platforms.*.is_thread' => ['boolean'],
            'platforms.*.thread_tweets' => ['array', 'max:25'],
            'platforms.*.thread_tweets.*' => ['string', 'max:280'],
        ];
    }
}
