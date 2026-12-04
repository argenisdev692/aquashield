<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Data;

use Illuminate\Validation\Rule;
use Shared\Support\Pagination;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class ContactSupportFilterData extends Data
{
    public const string STATUS_READ = 'read';

    public const string STATUS_UNREAD = 'unread';

    private const string DEFAULT_SORT = '-created_at';

    /** @var list<string> */
    private const array SORTS = [
        'last_name',
        '-last_name',
        'subject',
        '-subject',
        'created_at',
        '-created_at',
    ];

    public function __construct(
        public ?string $search = null,
        public ?string $status = null,
        public bool $trashed = false,
        public string $sort = self::DEFAULT_SORT,
        public int $page = 1,
        public int $perPage = Pagination::DEFAULT_PER_PAGE,
    ) {}

    /**
     * Adapt the shared table query shape (`filter[status]`, `filter[trashed]`).
     *
     * @param array<string, mixed> $query
     */
    public static function forTableQuery(array $query): self
    {
        $filter = $query['filter'] ?? [];
        $nested = is_array($filter) ? $filter : [];

        return self::validateAndCreate([
            'search' => $query['search'] ?? null,
            'status' => $nested['status'] ?? null,
            'trashed' => $nested['trashed'] ?? false,
            'sort' => $query['sort'] ?? self::DEFAULT_SORT,
            'page' => $query['page'] ?? 1,
            'per_page' => $query['per_page'] ?? Pagination::DEFAULT_PER_PAGE,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', Rule::in([self::STATUS_READ, self::STATUS_UNREAD])],
            'trashed' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'required', 'string', Rule::in(self::SORTS)],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Pagination::MAX_PAGE],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Pagination::MAX_PER_PAGE],
        ];
    }
}
