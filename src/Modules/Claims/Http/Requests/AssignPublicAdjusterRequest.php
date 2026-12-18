<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;

final class AssignPublicAdjusterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateClaim->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['public_adjuster_uuid' => ['required', 'uuid']];
    }
}
