<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Keeps a list of rows numbered 1 to n. Call inside the sheet's lock. */
final class Ordering
{
    /**
     * @template TModel of Model
     *
     * @param Collection<int, TModel> $rows all of them
     * @param list<string> $uuids the new order, naming every row exactly once
     *
     * @throws ValidationException
     */
    public static function arrange(Collection $rows, array $uuids, string $column): void
    {
        // A base collection: Eloquent's `only()` matches primary keys, not these.
        $byUuid = $rows->toBase()->keyBy('uuid');

        if (count($uuids) !== $byUuid->count() || $byUuid->only($uuids)->count() !== $byUuid->count()) {
            throw ValidationException::withMessages(['uuids' => 'The list changed. Reload the page and try again.']);
        }

        self::number(array_map(static fn (string $uuid): Model => $byUuid->get($uuid), $uuids), $column);
    }

    /** @param array<array-key, Model> $rows in their final order */
    public static function number(array $rows, string $column): void
    {
        $position = 0;

        foreach ($rows as $row) {
            $row->setAttribute($column, ++$position);
            $row->save();
        }
    }
}
