<?php

declare(strict_types=1);

namespace Modules\ClaimStatuses\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\ClaimStatuses\Support\ClaimStatusValidation;
use Shared\Domain\Enums\Permission;

final class StoreClaimStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateClaimStatus->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ClaimStatusValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ClaimStatusValidation::normalize($this->only(['claim_status_name', 'background_color'])));
    }
}
