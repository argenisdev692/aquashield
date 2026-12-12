<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;

final class BulkDeletePropertiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::BulkDeleteProperty->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return BulkUuidsData::rules();
    }
}
