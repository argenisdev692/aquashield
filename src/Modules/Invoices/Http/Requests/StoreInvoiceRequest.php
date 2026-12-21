<?php

declare(strict_types=1);

namespace Modules\Invoices\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Invoices\Support\InvoiceInput;
use Modules\Invoices\Support\InvoiceValidation;
use Shared\Domain\Enums\Permission;

final class StoreInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateInvoice->value) ?? false;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $rules = InvoiceValidation::rules();
        // Lines left out are copied from the estimate.
        $rules['items'][0] = 'sometimes';

        return [
            'claim_uuid' => ['required', 'uuid'],
            'estimate_uuid' => ['required', 'uuid'],
            // Made once per invoice the client means to create, and sent again on a retry.
            'idempotency_key' => ['sometimes', 'nullable', 'uuid'],
            ...$rules,
        ];
    }

    public function content(): InvoiceInput
    {
        return InvoiceInput::fromValidated($this->validated());
    }

    public function claimUuid(): string
    {
        return (string) $this->validated('claim_uuid');
    }

    public function estimateUuid(): string
    {
        return (string) $this->validated('estimate_uuid');
    }

    /** The client's key for this one invoice, or null when it sent none. */
    public function idempotencyKey(): ?string
    {
        $key = $this->validated('idempotency_key');

        return is_string($key) ? $key : null;
    }
}
