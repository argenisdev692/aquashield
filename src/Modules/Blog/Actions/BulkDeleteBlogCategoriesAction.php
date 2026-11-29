<?php

declare(strict_types=1);

namespace Modules\Blog\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Support\BlogCategoryCache;
use Shared\Domain\Ports\AuditPort;

final readonly class BulkDeleteBlogCategoriesAction
{
    public function __construct(private AuditPort $audit) {}

    /** @param list<string> $uuids */
    public function execute(array $uuids, User $actor): int
    {
        $affected = DB::transaction(function () use ($uuids, $actor): int {
            $count = 0;

            $categories = BlogCategory::query()
                ->whereIn('uuid', $uuids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($categories as $category) {
                if ($category->delete()) {
                    $this->audit->log('blog.category.deleted', $category, ['bulk' => true], $actor, 'blog.category');
                    $count++;
                }
            }

            return $count;
        }, attempts: 3);

        BlogCategoryCache::flush();

        return $affected;
    }
}
