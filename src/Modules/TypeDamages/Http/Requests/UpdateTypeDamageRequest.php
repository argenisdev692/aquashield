<?php

declare(strict_types=1);

namespace Modules\TypeDamages\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\TypeDamages\Support\TypeDamageValidation;
use Shared\Domain\Enums\Permission;

final class UpdateTypeDamageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateTypeDamage->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $uuid = $this->route('uuid');

        return TypeDamageValidation::rules(is_string($uuid) ? $uuid : null, partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(TypeDamageValidation::normalize($this->only(['type_damage_name'])));
    }
}
