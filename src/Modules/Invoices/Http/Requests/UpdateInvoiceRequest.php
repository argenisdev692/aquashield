<?php

declare(strict_types=1);

namespace Modules\Invoices\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Invoices\Support\InvoiceInput;
use Modules\Invoices\Support\InvoiceValidation;
use Shared\Domain\Enums\Permission;
use Shared\Support\StaleEditRule;

final class UpdateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateInvoice->value) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...InvoiceValidation::rules(), ...StaleEditRule::rules()];
    }

    public function content(): InvoiceInput
    {
        return InvoiceInput::fromValidated($this->validated());
    }

    /** The `updated_at` the person reviewed, or null when none was sent. */
    public function seenAt(): ?string
    {
        $seen = $this->validated('updated_at');

        return is_string($seen) ? $seen : null;
    }
}
