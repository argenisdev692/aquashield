<?php

declare(strict_types=1);

namespace Modules\Portfolios\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Portfolios\Support\ProjectTypeValidation;
use Shared\Domain\Enums\Permission;

final class StoreProjectTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateProjectType->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ProjectTypeValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ProjectTypeValidation::normalize($this->only(['title'])));
    }
}
