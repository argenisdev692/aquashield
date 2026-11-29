<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Persistence\Eloquent\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostEloquentModel;

/**
 * One search contract for the admin and public post queries.
 *
 * PostgreSQL uses its built-in full-text search (no extension required); the
 * expression here is the exact expression indexed by the migration. SQLite and
 * other test/development drivers keep the previous LIKE behaviour.
 */
final class PostSearch
{
    public const string TSVECTOR_EXPRESSION = "to_tsvector('english', post_title || ' ' || coalesce(post_excerpt, ''))";

    /**
     * @param Builder<PostEloquentModel> $query
     * @return Builder<PostEloquentModel>
     */
    public static function apply(Builder $query, string $search): Builder
    {
        $search = trim($search);

        if ($search === '') {
            return $query;
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            return $query->whereRaw(
                self::TSVECTOR_EXPRESSION." @@ plainto_tsquery('english', ?)",
                [$search],
            );
        }

        $term = '%'.$search.'%';

        return $query->where(function (Builder $query) use ($term): void {
            $query->where('post_title', 'like', $term)
                ->orWhere('post_excerpt', 'like', $term);
        });
    }
}
