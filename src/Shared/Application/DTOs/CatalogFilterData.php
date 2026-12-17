<?php

declare(strict_types=1);

namespace Shared\Application\DTOs;

use Illuminate\Validation\Rule;
use Shared\Support\Pagination;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The list contract of a reference catalogue; subclasses only name what sorts. */
#[MapInputName(SnakeCaseMapper::class)]
abstract class CatalogFilterData extends Data
{
    public function __construct(
        public ?string $search = null,
        public bool $trashed = false,
        public string $sort = '',
        public int $page = 1,
        public int $perPage = Pagination::DEFAULT_PER_PAGE,
    ) {}

    /** @return non-empty-list<string> sortable columns; the first is the default order */
    abstract public static function sortable(): array;

    /**
     * Adapt the shared table query shape (`filter[trashed]`); API clients may
     * send `trashed` directly.
     *
     * @param array<string, mixed> $query
     */
    public static function forTableQuery(array $query): static
    {
        return static::validateAndCreate(static::tableInput($query));
    }

    /**
     * The payload that gets validated. A subclass with one more filter extends
     * it here.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    protected static function tableInput(array $query): array
    {
        $filter = $query['filter'] ?? [];
        $nested = is_array($filter) ? $filter : [];
        $trashed = $nested['trashed'] ?? $query['trashed'] ?? false;

        return [
            'search' => $query['search'] ?? null,
            // A query string spells the documented boolean as a word, which the `boolean` rule refuses.
            'trashed' => match ($trashed) {
                'true' => true,
                'false' => false,
                default => $trashed,
            },
            'sort' => $query['sort'] ?? static::sortable()[0],
            'page' => $query['page'] ?? 1,
            'per_page' => $query['per_page'] ?? Pagination::DEFAULT_PER_PAGE,
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        $sorts = [];

        foreach (static::sortable() as $column) {
            $sorts[] = $column;
            $sorts[] = '-'.$column;
        }

        return [
            'search' => ['nullable', 'string', 'max:150'],
            'trashed' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'required', 'string', Rule::in($sorts)],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Pagination::MAX_PAGE],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Pagination::MAX_PER_PAGE],
        ];
    }
}
