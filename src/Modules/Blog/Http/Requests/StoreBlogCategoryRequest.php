<?php

declare(strict_types=1);

namespace Modules\Blog\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Modules\Blog\Support\BlogCategoryPermissions;
use Modules\Blog\Support\BlogCategoryValidation;

final class StoreBlogCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof User
            && $this->user()->can(BlogCategoryPermissions::Create);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return BlogCategoryValidation::mutationRules();
    }
}
