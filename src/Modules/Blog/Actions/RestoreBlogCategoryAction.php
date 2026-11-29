<?php

declare(strict_types=1);

namespace Modules\Blog\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Blog\Models\BlogCategory;
use Modules\Blog\Support\BlogCategoryCache;
use Shared\Domain\Ports\AuditPort;

final readonly class RestoreBlogCategoryAction
{
    public function __construct(private AuditPort $audit) {}

    public function execute(string $uuid, User $actor): BlogCategory
    {
        $category = DB::transaction(function () use ($uuid, $actor): BlogCategory {
            $locked = BlogCategory::onlyTrashed()
                ->whereUuid($uuid)
                ->lockForUpdate()
                ->firstOrFail();

            $locked->restore();
            $this->audit->log('blog.category.restored', $locked, [], $actor, 'blog.category');

            return $locked;
        }, attempts: 3);

        BlogCategoryCache::flush();

        return $category;
    }
}
