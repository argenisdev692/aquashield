<?php

declare(strict_types=1);

namespace Modules\Blog\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;
use Modules\Blog\Data\BlogCategoryFilterData;
use Modules\Blog\Models\BlogCategory;

final class BlogCategoryQuery
{
    public function paginate(BlogCategoryFilterData $filters): LengthAwarePaginator
    {
        return $this->filtered($filters)
            ->with('user:id,uuid,first_name,last_name')
            /* One subquery for the page: the admin list shows how many posts use a category. */
            ->withCount('posts')
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);
    }

    public function count(BlogCategoryFilterData $filters): int
    {
        return $this->filtered($filters)->count();
    }

    /** @return LazyCollection<int, BlogCategory> */
    public function stream(BlogCategoryFilterData $filters): LazyCollection
    {
        return $this->filtered($filters)
            ->with('user:id,uuid,first_name,last_name')
            ->lazy(200);
    }

    public function findByUuid(string $uuid, bool $withTrashed = false): ?BlogCategory
    {
        $query = BlogCategory::query()
            ->with('user:id,uuid,first_name,last_name')
            ->withCount('posts')
            ->whereUuid($uuid);

        if ($withTrashed) {
            $query->withTrashed();
        }

        return $query->first();
    }

    /** @return Builder<BlogCategory> */
    private function filtered(BlogCategoryFilterData $filters): Builder
    {
        $query = BlogCategory::query();

        if ($filters->trashed) {
            $query->onlyTrashed();
        }

        $query
            ->when($filters->status !== null, fn (Builder $query): Builder => $query->where(
                'status',
                $filters->status,
            ))
            ->when($filters->search !== null, fn (Builder $query): Builder => $query->where(
                function (Builder $search) use ($filters): void {
                    $term = '%'.$filters->search.'%';

                    $search->where('blog_category_name', 'like', $term)
                        ->orWhere('blog_category_slug', 'like', $term)
                        ->orWhere('blog_category_description', 'like', $term);
                },
            ));

        $descending = str_starts_with($filters->sort, '-');
        $field = $descending ? substr($filters->sort, 1) : $filters->sort;

        return $query
            ->orderBy($field, $descending ? 'desc' : 'asc')
            ->orderBy('uuid');
    }
}
