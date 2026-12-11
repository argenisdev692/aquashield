<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;

/** The full set of public adjusters a file is shared with; an empty list unshares it. */
final class SyncEsxFileAssignmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::AssignEsxFile->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            // Capped: each new id is checked against the database.
            'public_adjuster_uuids' => ['present', 'array', 'max:50'],
            'public_adjuster_uuids.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    /** @return array<int, string> */
    public function adjusterUuids(): array
    {
        /** @var array<int, string> */
        return $this->safe()->array('public_adjuster_uuids');
    }
}
