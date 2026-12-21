<?php

declare(strict_types=1);

namespace Modules\Estimates\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;
use Shared\Support\StaleEditRule;

/**
 * Send, reopen, approve and reject carry only the version the person reviewed.
 * Which of the two permissions a move needs is the route's; this is the family.
 */
final class MoveEstimateStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->can(Permission::UpdateEstimate->value) || $user->can(Permission::ApproveEstimate->value));
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return StaleEditRule::rules();
    }

    /** The `updated_at` the person reviewed, or null when none was sent. */
    public function seenAt(): ?string
    {
        $seen = $this->validated('updated_at');

        return is_string($seen) ? $seen : null;
    }
}
