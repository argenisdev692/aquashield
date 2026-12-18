<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Claims\Support\ClaimAccess;
use Modules\Claims\Support\ClaimValidation;
use Shared\Domain\Enums\Permission;

final class UpdateClaimRequest extends FormRequest
{
    /** The row check runs here too, so a stranger's claim answers 403 before any field is validated. */
    public function authorize(): bool
    {
        $actor = $this->user();

        if (! $actor instanceof User || ! $actor->can(Permission::UpdateClaim->value)) {
            return false;
        }

        ClaimAccess::find($actor, (string) $this->route('uuid'));

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return app(ClaimValidation::class)->rules((string) $this->route('uuid'));
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return app(ClaimValidation::class)->attributes($this->rules());
    }

    protected function prepareForValidation(): void
    {
        $this->merge(app(ClaimValidation::class)->normalize($this->all()));
    }
}
