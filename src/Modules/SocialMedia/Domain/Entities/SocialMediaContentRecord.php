<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Domain\Entities;

use DateTimeInterface;
use Modules\SocialMedia\Domain\Enums\BrandVoice;
use Modules\SocialMedia\Domain\Enums\BusinessGoal;
use Modules\SocialMedia\Domain\Enums\ContentLanguage;
use Modules\SocialMedia\Domain\Enums\FunnelStage;
use Modules\SocialMedia\Domain\Enums\SocialMediaContentStatus;

/**
 * The read/write contract the Application layer needs from a content package.
 *
 * Eloquent implements it in Infrastructure; Application and Domain never name
 * the ORM. This is deliberately a small projection, not a second model: only
 * fields the use cases actually read are exposed.
 */
interface SocialMediaContentRecord
{
    public function getId(): int;

    public function getUuid(): string;

    public function getNiche(): ?string;

    public function getTopic(): string;

    public function getAngle(): ?string;

    public function getHook(): ?string;

    public function getKeyTrend(): ?string;

    public function getAudience(): ?string;

    public function getBusinessGoal(): BusinessGoal;

    public function getBrandVoice(): BrandVoice;

    public function getProvider(): string;

    public function getHeadline(): ?string;

    public function getBody(): ?string;

    public function getCallToAction(): ?string;

    /**
     * @return list<string>
     */
    public function getHashtags(): array;

    public function getCoverImageUrl(): ?string;

    public function getCoverImagePrompt(): ?string;

    /**
     * @return array<string, mixed>|null
     */
    public function getScores(): ?array;

    public function getOverallScoreAvg(): ?int;

    public function getQualityWarning(): bool;

    public function getQualityWarningMessage(): ?string;

    public function getCreatedAt(): DateTimeInterface;

    public function getAuthorName(): ?string;

    public function getFunnelStage(): FunnelStage;

    public function getLanguage(): ContentLanguage;

    /**
     * @return array<string, mixed>|null
     */
    public function getPlatforms(): ?array;

    public function getPublishedAt(): ?DateTimeInterface;

    public function getScheduledAt(): ?DateTimeInterface;

    public function getStatus(): SocialMediaContentStatus;

    public function getAllScoresPass(): bool;

    public function isSuspended(): bool;
}
