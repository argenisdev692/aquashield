<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;

final class MarkContactSupportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateContactSupport->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['read' => ['required', 'boolean']];
    }
}
