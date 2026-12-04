<?php

declare(strict_types=1);

namespace Modules\ServiceCategories\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;

final class BulkRestoreServiceCategoriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::BulkRestoreServiceCategory->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return BulkUuidsData::rules();
    }
}
