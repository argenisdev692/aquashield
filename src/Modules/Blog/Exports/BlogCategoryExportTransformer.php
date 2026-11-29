<?php

declare(strict_types=1);

namespace Modules\Blog\Exports;

use Modules\Blog\Models\BlogCategory;
use Shared\Support\SpreadsheetCell;

final class BlogCategoryExportTransformer
{
    /** @return array<string, scalar|null> */
    public static function transform(BlogCategory $category): array
    {
        $author = $category->relationLoaded('user') ? $category->user : null;

        return [
            'uuid' => SpreadsheetCell::sanitise($category->uuid),
            'blog_category_name' => SpreadsheetCell::sanitise($category->blog_category_name),
            'blog_category_slug' => SpreadsheetCell::sanitise($category->blog_category_slug),
            'blog_category_description' => SpreadsheetCell::sanitise($category->blog_category_description),
            'blog_category_image' => SpreadsheetCell::sanitise($category->blog_category_image),
            'status' => SpreadsheetCell::sanitise($category->status),
            'created_by' => SpreadsheetCell::sanitise(
                $author === null ? null : trim($author->first_name.' '.$author->last_name),
            ),
            'created_at' => SpreadsheetCell::sanitise($category->created_at?->toDateTimeString()),
            'updated_at' => SpreadsheetCell::sanitise($category->updated_at?->toDateTimeString()),
            'deleted_at' => SpreadsheetCell::sanitise($category->deleted_at?->toDateTimeString()),
        ];
    }
}
