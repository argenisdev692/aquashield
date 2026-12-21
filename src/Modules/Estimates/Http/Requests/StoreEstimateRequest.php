<?php

declare(strict_types=1);

namespace Modules\Estimates\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Estimates\Support\EstimateValidation;
use Shared\Domain\Enums\Permission;

final class StoreEstimateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateEstimate->value) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = EstimateValidation::rules();
        // A supplement takes its type from the estimate it adds to.
        $rules['type'] = ['required_without:parent_uuid', ...array_slice($rules['type'], 2)];
        // A new draft may start without lines.
        $rules['items'][0] = 'sometimes';

        return [
            'claim_uuid' => ['required', 'uuid'],
            'parent_uuid' => ['sometimes', 'nullable', 'uuid'],
            ...$rules,
        ];
    }
}
