<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Commands;

use Modules\SocialMedia\Application\DTOs\SocialMediaPlatformUpdateData;
use Modules\SocialMedia\Application\DTOs\UpdateSocialMediaContentData;
use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Application\Support\SocialMediaTextSanitizer;
use Modules\SocialMedia\Domain\Entities\SocialMediaContentRecord;
use Modules\SocialMedia\Domain\Enums\SocialMediaContentStatus;
use Modules\SocialMedia\Domain\Exceptions\InvalidSocialMediaStatusTransitionException;

/**
 * Persists the human review/edit pass over an AI-generated package.
 * Authorization (permission:UPDATE_SOCIAL_MEDIA) is enforced at the route.
 */
final readonly class UpdateSocialMediaContentHandler
{
    public function __construct(
        private SocialMediaContentRepositoryPort $content,
        private SocialMediaTextSanitizer $sanitizer,
    ) {}

    public function handle(SocialMediaContentRecord $content, UpdateSocialMediaContentData $data): SocialMediaContentRecord
    {
        $current = $content->getStatus();

        if ($current === SocialMediaContentStatus::Published && $data->status !== 'published') {
            throw InvalidSocialMediaStatusTransitionException::cannotUnpublish();
        }

        if ($current !== SocialMediaContentStatus::Published && $data->status === 'published') {
            throw InvalidSocialMediaStatusTransitionException::cannotPublishFrom($current->value);
        }

        $attributes = [
            'headline' => $this->sanitizer->clean($data->headline),
            'body' => $this->sanitizer->clean($data->body),
            'call_to_action' => $this->sanitizer->clean($data->callToAction),
            'hashtags' => $this->sanitizer->hashtags($data->hashtags),
            'status' => $data->status,
            'scheduled_at' => $current === SocialMediaContentStatus::Published
                ? null
                : $data->scheduledAt,
        ];

        if ($data->platforms !== null) {
            $attributes['platforms'] = $this->mergePlatforms($content, $data->platforms);
        }

        return $this->content->update($content->getUuid(), $attributes);
    }

    /**
     * @param list<SocialMediaPlatformUpdateData> $updates
     * @return array<string, array<string, mixed>>
     */
    private function mergePlatforms(SocialMediaContentRecord $content, array $updates): array
    {
        $platforms = $content->getPlatforms() ?? [];

        foreach ($updates as $update) {
            $name = $update->platform;
            $existing = $platforms[$name] ?? [];
            $existing = is_array($existing) ? $existing : [];
            $adapted = $this->sanitizer->clean($update->adaptedContent) ?? '';
            $threadTweets = array_values(array_filter(array_map(
                fn (string $tweet): string => $this->sanitizer->clean($tweet) ?? '',
                $update->threadTweets,
            )));

            $platforms[$name] = [
                ...$existing,
                'platform' => $name,
                'adapted_content' => $adapted,
                'character_count' => mb_strlen($adapted),
                'hashtags' => $this->sanitizer->hashtags($update->hashtags),
                'is_thread' => $update->isThread,
                'thread_tweets' => $threadTweets,
            ];
        }

        return $platforms;
    }
}
