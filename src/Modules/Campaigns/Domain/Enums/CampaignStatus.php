<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Enums;

/**
 * Campaign Studio lifecycle.
 *
 * The status is an explicit state machine, not a label: every handler that
 * moves a row asks {@see self::canTransitionTo()} first. Assets and video are
 * only reachable after the script approval gate, and video only after the
 * second (cost) confirmation.
 */
enum CampaignStatus: string
{
    case Draft = 'draft';
    case ScriptGenerating = 'script_generating';
    case ScriptReview = 'script_review';
    case ScriptApproved = 'script_approved';
    case AssetsGenerating = 'assets_generating';
    case AssetsReview = 'assets_review';
    case VideoGenerationPending = 'video_generation_pending';
    case VideoGenerating = 'video_generating';
    case AssemblyPending = 'assembly_pending';
    case Assembling = 'assembling';
    case Completed = 'completed';
    case Failed = 'failed';
    case Published = 'published';
    case Scheduled = 'scheduled';

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->allowedTransitions(), true);
    }

    /**
     * A status in which the script/storyboard can still be edited.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::ScriptReview, self::ScriptApproved], true);
    }

    /**
     * A status in which a generation worker is expected to be running.
     */
    public function isBusy(): bool
    {
        return in_array($this, [
            self::ScriptGenerating,
            self::AssetsGenerating,
            self::VideoGenerating,
            self::Assembling,
        ], true);
    }

    /**
     * @return list<self>
     */
    private function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::ScriptGenerating, self::ScriptReview, self::Failed],
            self::ScriptGenerating => [self::ScriptReview, self::Failed],
            self::ScriptReview => [self::ScriptGenerating, self::ScriptApproved, self::Failed],
            self::ScriptApproved => [
                self::ScriptReview,
                self::AssetsGenerating,
                self::Published,
                self::Scheduled,
                self::Failed,
            ],
            self::AssetsGenerating => [self::AssetsReview, self::ScriptReview, self::Failed],
            self::AssetsReview => [
                self::AssetsGenerating,
                self::ScriptReview,
                self::VideoGenerationPending,
                self::Completed,
                self::Failed,
            ],
            self::VideoGenerationPending => [self::VideoGenerating, self::Failed],
            self::VideoGenerating => [self::AssemblyPending, self::Failed],
            self::AssemblyPending => [self::Assembling, self::Failed],
            self::Assembling => [self::Completed, self::Failed],
            // A completed campaign can return to assets review when one clip
            // is regenerated without rebuilding the whole video.
            self::Completed => [
                self::Published,
                self::Scheduled,
                self::AssetsReview,
                self::AssetsGenerating,
                self::ScriptReview,
                self::AssemblyPending,
            ],
            self::Failed => [
                self::ScriptGenerating,
                self::AssetsGenerating,
                self::VideoGenerationPending,
                self::AssemblyPending,
                self::ScriptReview,
            ],
            self::Published => [self::Draft, self::Scheduled],
            self::Scheduled => [self::Published, self::Draft],
        };
    }
}
