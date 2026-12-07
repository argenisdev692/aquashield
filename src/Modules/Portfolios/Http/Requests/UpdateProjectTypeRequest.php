<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Portfolios\Support\ProjectTypeValidation;
use Shared\Domain\Enums\Permission;

final class UpdateProjectTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateProjectType->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        // The route parameter only: a `uuid` in the body must never choose which record is excluded.
        return ProjectTypeValidation::rules((string) $this->route('uuid'), partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ProjectTypeValidation::normalize($this->only(['title'])));
    }
}
