<?php

declare(strict_types=1);

namespace Modules\Campaigns\Data;

use Illuminate\Validation\Rule;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Human review/edit pass over an AI-generated campaign (content is always
 * AI-born in v1 — there is no manual "create" form, only generate → review →
 * publish). Per-platform copy is edited by re-running generation, not by
 * hand here; this DTO covers the master fields + lifecycle the review screen
 * actually exposes.
 *
 * `published` is deliberately NOT an accepted value: publishing has its own
 * route, its own `PUBLISH_CAMPAIGNS` capability and an explicit `confirm`
 * field. Scheduling is accepted here but re-authorized in
 * `UpdateCampaignRequest`,
 * because a scheduled row publishes itself without another human click.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class UpdateCampaignData extends Data
{
    /**
     * @param list<string> $hashtags
     * @param list<string> $leadFormQuestions
     */
    public function __construct(
        public string $headline,
        public string $primaryText,
        public ?string $description,
        public string $callToAction,
        public array $hashtags,
        public array $leadFormQuestions,
        public string $status,
        public ?string $scheduledAt = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'headline' => ['required', 'string', 'max:255'],
            'primary_text' => ['required', 'string'],
            'description' => ['nullable', 'string', 'max:500'],
            'call_to_action' => ['required', 'string', 'max:100'],
            'hashtags' => ['array', 'max:20'],
            'hashtags.*' => ['string', 'max:50'],
            'lead_form_questions' => ['array', 'max:10'],
            'lead_form_questions.*' => ['string', 'max:255'],
            'status' => ['required', 'string', Rule::in([
                'draft', 'script_review', 'scheduled',
            ])],
            'scheduled_at' => ['nullable', 'date', 'after:now', 'required_if:status,scheduled'],
        ];
    }

    /**
     * The reviewer-signed-off fields, in the same shape as
     * {@see CampaignRecord::scriptSnapshot()}.
     * A difference between the two fingerprints is what bumps the script
     * version and revokes approval.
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
