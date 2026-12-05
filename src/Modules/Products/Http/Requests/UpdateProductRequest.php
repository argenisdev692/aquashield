<?php

declare(strict_types=1);

namespace Modules\Products\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Products\Support\ProductValidation;
use Shared\Domain\Enums\Permission;

final class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateProduct->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ProductValidation::rules(partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ProductValidation::normalize($this->only(['product_name'])));
    }
}
