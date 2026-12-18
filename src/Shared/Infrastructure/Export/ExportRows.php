<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Export;

use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The rows of an export in the list's order, loaded a page at a time from a set
 * fixed at the start. A write during the download can then neither repeat a row
 * nor push one past a page boundary, which offset paging does. A row that stops
 * matching meanwhile is left out.
 */
final class ExportRows
{
    private const int CHUNK = 500;

    /**
     * @template TModel of Model
     *
     * @param Builder<TModel> $query already filtered and sorted
     * @return Generator<int, TModel>
     */
    public static function inListOrder(Builder $query, int $limit, int $chunk = self::CHUNK): Generator
    {
        $key = $query->getModel()->getQualifiedKeyName();
        $ids = (clone $query)->toBase()->select($key)->limit($limit)->pluck($query->getModel()->getKeyName())->all();

        foreach (array_chunk($ids, max(1, $chunk)) as $page) {
            $rows = (clone $query)->whereKey($page)->get()->keyBy(static fn (Model $row): string => (string) $row->getKey());

            foreach ($page as $id) {
                $row = $rows->get((string) $id);

                if ($row !== null) {
                    yield $row;
                }
            }
        }
    }
}
