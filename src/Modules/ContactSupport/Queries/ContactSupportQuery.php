<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Queries;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\ContactSupport\Data\ContactSupportFilterData;
use Modules\ContactSupport\Models\ContactSupport;
use Shared\Support\SearchPattern;

final class ContactSupportQuery
{
    /** The list never loads the message body, phone or consent evidence. */
    private const array LIST_COLUMNS = [
        'uuid',
        'first_name',
        'last_name',
        'email',
        'subject',
        'readed',
        'created_at',
        'deleted_at',
    ];

    private const int PREVIEW_SIZE = 5;

    private const array SEARCH_COLUMNS = ['first_name', 'last_name', 'email', 'subject'];

    public function paginate(ContactSupportFilterData $filters): LengthAwarePaginator
    {
        $query = ContactSupport::query()->select(self::LIST_COLUMNS);

        if ($filters->trashed) {
            $query->onlyTrashed();
        }

        if ($filters->status !== null) {
            $query->where('readed', $filters->status === ContactSupportFilterData::STATUS_READ);
        }

        if ($filters->search !== null) {
            $this->search($query, $filters->search);
        }

        return $query
            ->orderBy(ltrim($filters->sort, '-'), str_starts_with($filters->sort, '-') ? 'desc' : 'asc')
            ->orderBy('uuid')
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);
    }

    /** Includes deleted messages: the detail screen offers to restore them. */
    public function findByUuid(string $uuid): ?ContactSupport
    {
        return ContactSupport::withTrashed()->where('uuid', $uuid)->first();
    }

    public function unreadCount(): int
    {
        return ContactSupport::query()->where('readed', false)->count();
    }

    /** @return Collection<int, ContactSupport> */
    public function latestUnread(): Collection
    {
        return ContactSupport::query()
            ->select(['uuid', 'first_name', 'last_name', 'subject', 'created_at'])
            ->where('readed', false)
            ->latest()
            ->orderBy('uuid')
            ->limit(self::PREVIEW_SIZE)
            ->get();
    }

    /**
     * Every word must match some column, so "Ada Lovelace" finds a first and
     * last name stored apart.
     *
     * @param Builder<ContactSupport> $query
     */
    private function search(Builder $query, string $term): void
    {
        foreach (preg_split('/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->where(static function (Builder $anyColumn) use ($word): void {
                foreach (self::SEARCH_COLUMNS as $column) {
                    $anyColumn->orWhere(static function (Builder $match) use ($column, $word): void {
                        SearchPattern::apply($match, $column, $word);
                    });
                }
            });
        }
    }
}
