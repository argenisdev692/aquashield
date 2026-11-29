<?php

declare(strict_types=1);

namespace Modules\Blog\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Support\BlogCategoryCache;

final class BulkDeleteBlogCategoriesAction
{
    /** @param list<string> $uuids */
    public function execute(array $uuids): int
    {
        $affected = DB::transaction(function () use ($uuids): int {
            $count = 0;

            foreach (BlogCategory::query()->whereIn('uuid', $uuids)->get() as $category) {
                if ($category->delete()) {
                    $count++;
                }
            }

            return $count;
        });

        BlogCategoryCache::flush();

        return $affected;
    }
}
