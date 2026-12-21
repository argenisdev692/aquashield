<?php

declare(strict_types=1);

namespace Modules\Estimates\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Estimates\Support\EstimateValidation;
use Shared\Domain\Enums\Permission;
use Shared\Support\StaleEditRule;

final class UpdateEstimateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateEstimate->value) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...EstimateValidation::rules(), ...StaleEditRule::rules()];
    }
}
