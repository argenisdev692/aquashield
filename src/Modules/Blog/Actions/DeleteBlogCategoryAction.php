<?php

declare(strict_types=1);

namespace Modules\Blog\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Support\BlogCategoryCache;

final class DeleteBlogCategoryAction
{
    public function execute(string $uuid): BlogCategory
    {
        $category = BlogCategory::query()->whereUuid($uuid)->firstOrFail();

        DB::transaction(fn (): bool => (bool) $category->delete());
        BlogCategoryCache::flush();

        return $category;
    }
}
