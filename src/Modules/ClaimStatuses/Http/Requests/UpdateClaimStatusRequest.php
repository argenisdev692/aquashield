<?php

declare(strict_types=1);

namespace Modules\ClaimStatuses\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\ClaimStatuses\Support\ClaimStatusValidation;
use Shared\Domain\Enums\Permission;

final class UpdateClaimStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateClaimStatus->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $uuid = $this->route('uuid');

        return ClaimStatusValidation::rules(is_string($uuid) ? $uuid : null, partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ClaimStatusValidation::normalize($this->only(['claim_status_name', 'background_color'])));
    }
}
