<?php

declare(strict_types=1);

namespace Modules\CauseOfLosses\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\CauseOfLosses\Support\CauseOfLossValidation;
use Shared\Domain\Enums\Permission;

final class UpdateCauseOfLossRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateCauseOfLoss->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $uuid = $this->route('uuid');

        return CauseOfLossValidation::rules(is_string($uuid) ? $uuid : null, partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CauseOfLossValidation::normalize($this->only(['cause_loss_name'])));
    }
}
