<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use InvalidArgumentException;
use Shared\Application\DTOs\SoftDeleteFilterData;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class PostFilterData extends SoftDeleteFilterData
{
    /** @var list<string> */
    public const array SORTABLE = ['created_at', 'post_title', 'post_status', 'published_at', 'seo_score'];

    public function __construct(
        ?string $search = null,
        ?string $status = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        public ?string $categoryUuid = null,
        public bool $trashed = false,
        public string $sortField = 'created_at',
        public int $sortOrder = -1,
    ) {
        parent::__construct($search, $status, $dateFrom, $dateTo);
    }

    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return [
            ...self::baseRules(),
            'status' => ['nullable', 'string', 'in:draft,published,scheduled'],
            'category_uuid' => ['nullable', 'uuid'],
            'trashed' => ['sometimes', 'boolean'],
            'sort_field' => ['sometimes', 'required', 'string', 'in:'.implode(',', self::SORTABLE)],
            'sort_order' => ['sometimes', 'required', 'integer', 'in:1,-1'],
        ];
    }

    /**
     * Normalize the shared web-table query shape without changing the REST
     * contract. Direct API keys remain accepted.
     *
     * @param array<string, mixed> $query
     */
    public static function forTableQuery(array $query): self
    {
        if (array_key_exists('filter', $query) && ! is_array($query['filter'])) {
            throw new InvalidArgumentException('The filter parameter must be an array.');
        }

        $nested = $query['filter'] ?? [];
        unset($query['filter']);
        $query = [...$query, ...$nested];
        $sort = $query['sort'] ?? null;

        if ($sort !== null && ! is_string($sort)) {
            throw new InvalidArgumentException('The sort parameter must be a string.');
        }

        if (is_string($sort) && $sort !== '') {
            $descending = str_starts_with($sort, '-');
            $query['sort_field'] = $descending ? substr($sort, 1) : $sort;
            $query['sort_order'] = $descending ? -1 : 1;
        }

        unset($query['sort']);

        return self::validateAndCreate($query);
    }

    public function resolvedSortField(): string
    {
        return in_array($this->sortField, self::SORTABLE, true) ? $this->sortField : 'created_at';
    }

    public function resolvedSortDirection(): string
    {
        return $this->sortOrder === 1 ? 'asc' : 'desc';
    }
}
