<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Campaigns\Data\UpdateCampaignData;
use Shared\Domain\Enums\Permission;

/**
 * Transport authorization for the human review pass.
 *
 * `UPDATE_CAMPAIGNS` is the route-level capability, but the review screen may
 * also move a campaign onto a schedule. Deferred publishing is still
 * publishing — the cron will flip it without another human in the loop — so the
 * target status is checked here against the stronger capability. Without this,
 * `UPDATE_CAMPAIGNS` silently implied `PUBLISH_CAMPAIGNS` (OWASP API5).
 *
 * `published` is not an accepted target at all: publishing has its own route,
 * its own permission and its explicit `confirm` field.
 *
 * Rules stay in {@see UpdateCampaignData}
 * so there is one validation contract; this class owns `authorize()` only.
 */
final class UpdateCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can(Permission::UpdateCampaign->value)) {
            return false;
        }

        if ($this->input('status') === 'scheduled') {
            return $user->can(Permission::PublishCampaign->value);
        }

        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
