<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Commands;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\SocialMedia\Application\DTOs\SocialMediaTopicIdeaData;
use Modules\SocialMedia\Application\DTOs\SuggestSocialMediaTopicsData;
use Modules\SocialMedia\Application\Ports\SocialMediaIdeaRepositoryPort;
use Modules\SocialMedia\Application\Ports\SocialMediaTopicIdeatorPort;
use Shared\Domain\Ports\AuditPort;

/**
 * Imperative AI action (no DB write). Every call is a real, billed provider
 * request, so it is meta-audited even though nothing is persisted yet.
 * Authorization (permission:CREATE_SOCIAL_MEDIA) is enforced at the route.
 */
final readonly class SuggestSocialMediaTopicsHandler
{
    public function __construct(
        private SocialMediaTopicIdeatorPort $ideator,
        private SocialMediaIdeaRepositoryPort $ideas,
        private AuditPort $audit,
    ) {}

    /**
     * @return list<SocialMediaTopicIdeaData>
     */
    public function handle(SuggestSocialMediaTopicsData $data, ?object $causer = null): array
    {
        $ideas = $this->ideator->suggestTopics($data, $causer);

        $persisted = 0;

        if ($data->persist) {
            $persisted = $this->ideas->saveSuggestions(
                $ideas,
                $causer instanceof Authenticatable ? (int) $causer->getAuthIdentifier() : null,
                $data->niche,
                $data->audience,
                $data->businessGoal,
            );
        }

        $this->audit->log(
            event: 'social_media.ai.topics_suggested',
            properties: [
                'provider' => $data->provider,
                'language' => $data->language,
                'niche' => $data->niche,
                'idea_count' => count($ideas),
                'persisted_ideas' => $persisted,
            ],
            causer: $causer,
            logName: 'social_media',
        );

        return $ideas;
    }
}
