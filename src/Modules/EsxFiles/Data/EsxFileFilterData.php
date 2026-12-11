<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Data;

use Shared\Application\DTOs\CatalogFilterData;
use Shared\Application\DTOs\Concerns\DateRangeFilterRules;
use Shared\Support\Pagination;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The list and export contract: the shared list filters plus uploader, assignee and creation dates. */
#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class EsxFileFilterData extends CatalogFilterData
{
    use DateRangeFilterRules;

    private const string DEFAULT_SORT = '-created_at';

    private const array EXTRA_FILTERS = ['uploaded_by', 'public_adjuster', 'date_from', 'date_to'];

    public function __construct(
        ?string $search = null,
        bool $trashed = false,
        string $sort = self::DEFAULT_SORT,
        int $page = 1,
        int $perPage = Pagination::DEFAULT_PER_PAGE,
        public ?string $uploadedBy = null,
        public ?string $publicAdjuster = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
    ) {
        parent::__construct($search, $trashed, $sort, $page, $perPage);
    }

    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['created_at', 'updated_at', 'file_name', 'file_size'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            ...self::dateRangeRules(),
            // After the trait: the list keeps the shared search limit.
            ...parent::rules(),
            'uploaded_by' => ['nullable', 'uuid'],
            'public_adjuster' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    protected static function tableInput(array $query): array
    {
        $filter = $query['filter'] ?? [];
        $nested = is_array($filter) ? $filter : [];
        $input = [...parent::tableInput($query), 'sort' => $query['sort'] ?? self::DEFAULT_SORT];

        foreach (self::EXTRA_FILTERS as $key) {
            $input[$key] = $nested[$key] ?? $query[$key] ?? null;
        }

        return $input;
    }
}
