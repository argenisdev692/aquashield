<?php

declare(strict_types=1);

namespace Modules\Products\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Products\Support\CategoryProductValidation;
use Shared\Domain\Enums\Permission;

final class UpdateCategoryProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateCategoryProduct->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $uuid = $this->route('uuid');

        return CategoryProductValidation::rules(is_string($uuid) ? $uuid : null, partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CategoryProductValidation::normalize($this->only(['category_product_name'])));
    }
}
