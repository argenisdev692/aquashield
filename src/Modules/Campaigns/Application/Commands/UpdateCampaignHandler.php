<?php

declare(strict_types=1);

namespace Modules\Campaigns\Application\Commands;

use Modules\Campaigns\Application\Ports\CampaignRepositoryPort;
use Modules\Campaigns\Data\UpdateCampaignData;
use Modules\Campaigns\Domain\Enums\CampaignStatus;
use Modules\Campaigns\Domain\Exceptions\CampaignApprovalRequiredException;
use Modules\Campaigns\Domain\Exceptions\InvalidCampaignTransitionException;
use Modules\Campaigns\Domain\Models\CampaignRecord;

/**
 * Persists the human review/edit pass over an AI-generated campaign.
 *
 * Any change to a signed-off field is a new script revision: the version is
 * bumped, every approval is cleared, and the campaign returns to
 * `script_review`. The write is optimistic — the expected version is checked
 * under a row lock, so two concurrent editors cannot silently overwrite each
 * other.
 */
final readonly class UpdateCampaignHandler
{
    public function __construct(private CampaignRepositoryPort $campaigns) {}

    public function handle(CampaignRecord $campaign, UpdateCampaignData $data): CampaignRecord
    {
        $attributes = [
            'headline' => $data->headline,
            'primary_text' => $data->primaryText,
            'description' => $data->description,
            'call_to_action' => $data->callToAction,
            'hashtags' => $data->hashtags,
            'lead_form_questions' => $data->leadFormQuestions,
            'scheduled_at' => $data->scheduledAt,
        ];

        $contentChanged = $this->fingerprint($data->scriptSnapshot()) !== $this->fingerprint($campaign->scriptSnapshot());

        if ($contentChanged) {
            $target = match ($campaign->status) {
                CampaignStatus::Draft => CampaignStatus::ScriptReview,
                CampaignStatus::Scheduled, CampaignStatus::Published => CampaignStatus::Draft,
                default => CampaignStatus::ScriptReview,
            };

            $attributes['script_version'] = $campaign->scriptVersion + 1;
            $attributes['approved_script_version'] = null;
            $attributes['approved_storyboard_version'] = null;
            $attributes['approved_snapshot_hash'] = null;
            $attributes['approved_at'] = null;
            $attributes['approved_by'] = null;
            $attributes['video_approved_at'] = null;
            $attributes['video_approved_by'] = null;
            $attributes['video_approval_hash'] = null;
        } else {
            $target = CampaignStatus::from($data->status);

            if ($target === CampaignStatus::Scheduled && ! $campaign->isScriptApproved()) {
                throw CampaignApprovalRequiredException::forAction('schedule it');
            }
        }

        if ($target !== $campaign->status && ! $campaign->status->canTransitionTo($target)) {
            throw InvalidCampaignTransitionException::between($campaign->status, $target);
        }

        $attributes['status'] = $target->value;

        return $this->campaigns->update(
            $campaign->uuid,
            $attributes,
            $contentChanged ? $campaign->scriptVersion : null,
        );
    }

    /**
     * Order-insensitive fingerprint: reordering hashtags or lead-form questions
     * is not a content change, so it must not revoke an approval.
     *
     * @param array<string, mixed> $snapshot
     */
    private function fingerprint(array $snapshot): string
    {
        $hashtags = $snapshot['hashtags'] ?? [];
        $questions = $snapshot['lead_form_questions'] ?? [];

        $hashtags = is_array($hashtags) ? array_map(strval(...), $hashtags) : [];
        $questions = is_array($questions) ? array_map(strval(...), $questions) : [];

        sort($hashtags);
        sort($questions);

        return hash('sha256', (string) json_encode([
            ...$snapshot,
            'hashtags' => $hashtags,
            'lead_form_questions' => $questions,
        ]));
    }
}
