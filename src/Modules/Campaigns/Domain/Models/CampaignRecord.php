<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Campaigns\Domain\Enums\CampaignAdFormat;
use Modules\Campaigns\Domain\Enums\CampaignBrandVoice;
use Modules\Campaigns\Domain\Enums\CampaignBusinessGoal;
use Modules\Campaigns\Domain\Enums\CampaignFunnelStage;
use Modules\Campaigns\Domain\Enums\CampaignLanguage;
use Modules\Campaigns\Domain\Enums\CampaignPlatform;
use Modules\Campaigns\Domain\Enums\CampaignStatus;

/**
 * Read model for one campaign, as the Application and Http layers see it.
 *
 * The repository port returns this instead of the Eloquent model so the
 * dependency points inward: Domain and Application never name the ORM
 * (`SKILL-ARCHITECTURE` §3, invariants 1 and 2). The Infrastructure adapter
 * maps a row onto it; nothing below Infrastructure can hydrate or save a model.
 *
 * Every property is readonly and already cast (enums, Carbon, arrays), so a
 * consumer never has to know a column's raw representation. Fields the list
 * query does not select are null rather than absent — the paginated list and
 * the detail view share one shape.
 */
final readonly class CampaignRecord
{
    /**
     * @param list<string>|null $hashtags
     * @param list<string>|null $leadFormQuestions
     * @param list<string>|null $targetingSuggestions
     * @param array<string, mixed>|null $platforms
     * @param array<string, mixed>|null $scores
     * @param list<string>|null $optimizationSuggestions
     * @param list<array<string, mixed>>|null $researchSources
     * @param list<string>|null $tavilyDataUsed
     * @param array<string, mixed>|null $aiDetectionRisk
     */
    public function __construct(
        public string $uuid,
        public CampaignStatus $status,
        public string $topic,
        public ?string $niche = null,
        public ?string $angle = null,
        public ?string $hook = null,
        public ?string $keyTrend = null,
        public ?string $audience = null,
        public ?CampaignBusinessGoal $businessGoal = null,
        public ?CampaignBrandVoice $brandVoice = null,
        public ?CampaignFunnelStage $funnelStage = null,
        public ?CampaignPlatform $platform = null,
        public ?CampaignAdFormat $adFormat = null,
        public ?CampaignLanguage $language = null,
        public ?string $provider = null,
        public ?CarbonImmutable $scheduledAt = null,
        public ?CarbonImmutable $publishedAt = null,
        public ?string $brief = null,
        public ?string $service = null,
        public ?string $offer = null,
        public ?string $additionalInstructions = null,
        public string $aspectRatio = '9:16',
        public int $targetDuration = 30,
        public ?string $voiceId = null,
        public int $scriptVersion = 1,
        public ?int $approvedScriptVersion = null,
        public ?int $approvedStoryboardVersion = null,
        public ?string $approvedSnapshotHash = null,
        public ?CarbonImmutable $approvedAt = null,
        public ?int $approvedBy = null,
        public ?CarbonImmutable $videoApprovedAt = null,
        public ?int $videoApprovedBy = null,
        public ?string $videoApprovalHash = null,
        public int $estimatedCostMinor = 0,
        public int $spentCostMinor = 0,
        public ?string $headline = null,
        public ?string $primaryText = null,
        public ?string $description = null,
        public ?string $callToAction = null,
        public ?array $hashtags = null,
        public ?array $leadFormQuestions = null,
        public ?array $targetingSuggestions = null,
        public ?array $platforms = null,
        public ?string $coverImagePath = null,
        public ?string $coverImageUrl = null,
        public ?string $coverImagePrompt = null,
        public ?array $scores = null,
        public ?int $audienceFitScore = null,
        public ?int $viralityScore = null,
        public ?int $roiPotentialScore = null,
        public ?int $leadQualityScore = null,
        public ?int $trendRelevanceScore = null,
        public ?int $overallScoreAvg = null,
        public ?string $successProbabilityLabel = null,
        public bool $allScoresPass = false,
        public ?int $iterationsRequired = null,
        public bool $qualityWarning = false,
        public ?string $qualityWarningMessage = null,
        public ?array $optimizationSuggestions = null,
        public ?array $researchSources = null,
        public ?array $tavilyDataUsed = null,
        public ?array $aiDetectionRisk = null,
        public ?int $createdBy = null,
        public ?string $creatorName = null,
        public ?CarbonImmutable $createdAt = null,
        public ?CarbonImmutable $updatedAt = null,
        public ?CarbonImmutable $deletedAt = null,
    ) {}

    public function isSuspended(): bool
    {
        return $this->deletedAt !== null;
    }

    /**
     * Approval is version-aware: it authorises exactly one script revision.
     * A later edit bumps `scriptVersion` and clears the approval, so a stale
     * approval can never gate expensive generation for content nobody read.
     */
    public function isScriptApproved(): bool
    {
        return $this->approvedScriptVersion !== null
            && $this->approvedScriptVersion === $this->scriptVersion;
    }

    /**
     * The six fields a reviewer signs off on. Their fingerprint is what a
     * version bump is compared against — status and scheduling are not part of
     * the script and must never invalidate an approval.
     *
     * @return array<string, mixed>
     */
    public function scriptSnapshot(): array
    {
        return [
            'headline' => $this->headline,
            'primary_text' => $this->primaryText,
            'description' => $this->description,
            'call_to_action' => $this->callToAction,
            'hashtags' => $this->hashtags,
            'lead_form_questions' => $this->leadFormQuestions,
        ];
    }
}
