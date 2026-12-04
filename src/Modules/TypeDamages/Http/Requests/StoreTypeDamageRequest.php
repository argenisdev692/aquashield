<?php

declare(strict_types=1);

namespace Modules\TypeDamages\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\TypeDamages\Support\TypeDamageValidation;
use Shared\Domain\Enums\Permission;

final class StoreTypeDamageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateTypeDamage->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return TypeDamageValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(TypeDamageValidation::normalize($this->only(['type_damage_name'])));
    }
}
