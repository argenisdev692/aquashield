<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;

final class ScopeSheetZoneNotesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateScopeSheet->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['notes' => ['present', 'nullable', 'string', 'max:2000']];
    }

    public function notes(): ?string
    {
        $value = $this->validated('notes');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
