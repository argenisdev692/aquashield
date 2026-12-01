<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Modules\SocialMedia\Domain\Entities\SocialMediaContentRecord;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Full review/edit payload for one social media content package.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class SocialMediaContentData extends Data
{
    /**
     * @param list<string> $hashtags
     * @param list<SocialMediaContentPlatformData> $platforms
     */
    public function __construct(
        public string $uuid,
        public ?string $niche,
        public string $topic,
        public ?string $angle,
        public ?string $hook,
        public ?string $keyTrend,
        public ?string $audience,
        public string $businessGoal,
        public string $brandVoice,
        public string $funnelStage,
        public string $language,
        public string $provider,
        public string $status,
        public ?string $scheduledAt,
        public ?string $publishedAt,
        public ?string $headline,
        public ?string $body,
        public ?string $callToAction,
        public array $hashtags,
        public array $platforms,
        public ?string $coverImageUrl,
        public ?string $coverImagePrompt,
        public ?ScoreSetData $scores,
        public ?int $overallScoreAvg,
        public bool $allScoresPass,
        public bool $qualityWarning,
        public ?string $qualityWarningMessage,
        public bool $isSuspended,
        public string $createdAt,
        public ?string $authorName,
    ) {}

    public static function fromRecord(SocialMediaContentRecord $record): self
    {
        $platforms = [];

        foreach ($record->getPlatforms() ?? [] as $name => $variation) {
            if (is_array($variation)) {
                $platforms[] = SocialMediaContentPlatformData::fromVariation((string) $name, $variation);
            }
        }

        return new self(
            uuid: $record->getUuid(),
            niche: $record->getNiche(),
            topic: $record->getTopic(),
            angle: $record->getAngle(),
            hook: $record->getHook(),
            keyTrend: $record->getKeyTrend(),
            audience: $record->getAudience(),
            businessGoal: $record->getBusinessGoal()->value,
            brandVoice: $record->getBrandVoice()->value,
            funnelStage: $record->getFunnelStage()->value,
            language: $record->getLanguage()->value,
            provider: $record->getProvider(),
            status: $record->getStatus()->value,
            scheduledAt: $record->getScheduledAt()?->format(\DateTimeInterface::ATOM),
            publishedAt: $record->getPublishedAt()?->format(\DateTimeInterface::ATOM),
            headline: $record->getHeadline(),
            body: $record->getBody(),
            callToAction: $record->getCallToAction(),
            hashtags: $record->getHashtags(),
            platforms: $platforms,
            coverImageUrl: $record->getCoverImageUrl(),
            coverImagePrompt: $record->getCoverImagePrompt(),
            scores: self::scoresFromRecord($record->getScores()),
            overallScoreAvg: $record->getOverallScoreAvg(),
            allScoresPass: $record->getAllScoresPass(),
            qualityWarning: $record->getQualityWarning(),
            qualityWarningMessage: $record->getQualityWarningMessage(),
            isSuspended: $record->isSuspended(),
            createdAt: $record->getCreatedAt()->format(\DateTimeInterface::ATOM),
            authorName: $record->getAuthorName(),
        );
    }

    /**
     * @param array<string, mixed>|null $scores
     */
    private static function scoresFromRecord(?array $scores): ?ScoreSetData
    {
        if ($scores === null || ! isset(
            $scores['human_writing_index'],
            $scores['virality_score'],
            $scores['engagement_score'],
            $scores['roi_score'],
            $scores['trend_alignment'],
            $scores['all_scores_pass'],
            $scores['overall_average'],
        )) {
            return null;
        }

        return ScoreSetData::from($scores);
    }
}
