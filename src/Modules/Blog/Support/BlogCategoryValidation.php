<?php

declare(strict_types=1);

namespace Modules\Blog\Support;

use Illuminate\Validation\Rule;
use Modules\Blog\Models\BlogCategory;

final class BlogCategoryValidation
{
    /** @return array<string, array<int, mixed>> */
    public static function mutationRules(?string $uuid = null, bool $partial = false): array
    {
        return [
            'blog_category_name' => [
                $partial ? 'sometimes' : 'required',
                'string',
                'max:150',
                Rule::unique('blog_categories', 'blog_category_name')->ignore($uuid, 'uuid'),
            ],
            'blog_category_slug' => [
                'sometimes',
                'nullable',
                'string',
                'max:180',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('blog_categories', 'blog_category_slug')->ignore($uuid, 'uuid'),
            ],
            'blog_category_description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'blog_category_image' => [
                'sometimes',
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'max:2048',
                'dimensions:min_width=32,min_height=32,max_width=4096,max_height=4096',
            ],
            'status' => [
                'sometimes',
                'required',
                'in:'.BlogCategory::STATUS_ACTIVE.','.BlogCategory::STATUS_SUSPENDED,
            ],
        ];
    }
}
