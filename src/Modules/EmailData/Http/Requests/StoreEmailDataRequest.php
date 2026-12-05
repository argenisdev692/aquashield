<?php

declare(strict_types=1);

namespace Modules\EmailData\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\EmailData\Support\EmailDataValidation;
use Shared\Domain\Enums\Permission;

final class StoreEmailDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateEmailData->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return EmailDataValidation::rules();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(EmailDataValidation::normalize($this->only(['email', 'phone'])));
    }
}
