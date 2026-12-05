<?php

declare(strict_types=1);

namespace Modules\EmailData\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\EmailData\Support\EmailDataValidation;
use Shared\Domain\Enums\Permission;

final class UpdateEmailDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateEmailData->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $uuid = $this->route('uuid');

        return EmailDataValidation::rules(is_string($uuid) ? $uuid : null, partial: true);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(EmailDataValidation::normalize($this->only(['email', 'phone'])));
    }
}
