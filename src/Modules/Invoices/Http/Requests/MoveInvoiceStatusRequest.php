<?php

declare(strict_types=1);

namespace Modules\Invoices\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Domain\Enums\Permission;
use Shared\Support\StaleEditRule;

/** Send, reopen, pay and cancel carry only the version the person reviewed. */
final class MoveInvoiceStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::UpdateInvoice->value) ?? false;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return StaleEditRule::rules();
    }

    /** The `updated_at` the person reviewed, or null when none was sent. */
    public function seenAt(): ?string
    {
        $seen = $this->validated('updated_at');

        return is_string($seen) ? $seen : null;
    }
}
