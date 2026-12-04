<?php

declare(strict_types=1);

namespace Modules\CauseOfLosses\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\CauseOfLosses\Support\CauseOfLossValidation;
use Shared\Domain\Enums\Permission;

final class StoreCauseOfLossRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateCauseOfLoss->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CauseOfLossValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CauseOfLossValidation::normalize($this->only(['cause_loss_name'])));
    }
}
