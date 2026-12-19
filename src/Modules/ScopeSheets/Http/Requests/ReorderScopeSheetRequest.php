<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;

/** The new order of a list, naming everything in it. */
final class ReorderScopeSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateScopeSheet->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'uuids' => ['required', 'array', 'min:1', 'max:50'],
            'uuids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /** @return list<string> */
    public function uuids(): array
    {
        $uuids = $this->validated('uuids');

        return is_array($uuids) ? array_values(array_filter($uuids, is_string(...))) : [];
    }
}
