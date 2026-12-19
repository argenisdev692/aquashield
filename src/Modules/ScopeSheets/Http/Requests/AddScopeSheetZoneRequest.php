<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;

final class AddScopeSheetZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateScopeSheet->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'zone_uuid' => ['required', 'uuid'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function zoneUuid(): string
    {
        return $this->string('zone_uuid')->value();
    }

    public function notes(): ?string
    {
        $value = $this->validated('notes');

        return is_string($value) && $value !== '' ? $value : null;
    }
}
