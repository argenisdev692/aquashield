<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;

final class SaveScopeSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $permission = $this->isMethod('POST') ? Permission::CreateScopeSheet : Permission::UpdateScopeSheet;

        return $this->user()?->can($permission->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['description' => ['present', 'nullable', 'string', 'max:255']];
    }

    public function description(): ?string
    {
        $value = $this->validated('description');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
