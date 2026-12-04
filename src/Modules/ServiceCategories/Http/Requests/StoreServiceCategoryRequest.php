<?php

declare(strict_types=1);

namespace Modules\ServiceCategories\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\ServiceCategories\Support\ServiceCategoryValidation;
use Shared\Domain\Enums\Permission;

final class StoreServiceCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateServiceCategory->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ServiceCategoryValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ServiceCategoryValidation::normalize($this->only(['category'])));
    }
}
