<?php

declare(strict_types=1);

namespace Modules\Blog\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Blog\Support\BlogCategoryPermissions;
use Shared\Application\DTOs\BulkUuidsData;

final class BulkRestoreBlogCategoriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User
            && $this->user()->can(BlogCategoryPermissions::BulkRestore);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return BulkUuidsData::rules();
    }
}
