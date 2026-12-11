<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Data;

use Shared\Application\DTOs\CatalogFilterData;
use Shared\Application\DTOs\Concerns\DateRangeFilterRules;
use Shared\Support\Pagination;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The list and export contract: the catalogue filters plus type, uploader, company, adjuster and creation dates. */
#[MapInputName(SnakeCaseMapper::class)]
#[MapOutputName(SnakeCaseMapper::class)]
final class DocumentTemplateFilterData extends CatalogFilterData
{
    use DateRangeFilterRules;

    private const string DEFAULT_SORT = '-created_at';

    private const array EXTRA_FILTERS = ['type', 'uploaded_by', 'alliance_company', 'public_adjuster', 'date_from', 'date_to'];

    public function __construct(
        ?string $search = null,
        bool $trashed = false,
        string $sort = self::DEFAULT_SORT,
        int $page = 1,
        int $perPage = Pagination::DEFAULT_PER_PAGE,
        public ?string $type = null,
        public ?string $uploadedBy = null,
        public ?string $allianceCompany = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public ?string $publicAdjuster = null,
    ) {
        parent::__construct($search, $trashed, $sort, $page, $perPage);
    }

    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['created_at', 'updated_at', 'template_name', 'template_type'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            ...self::dateRangeRules(),
            // After the trait: the list keeps the catalogue search limit.
            ...parent::rules(),
            'type' => ['nullable', 'string', 'max:100'],
            'uploaded_by' => ['nullable', 'uuid'],
            'alliance_company' => ['nullable', 'uuid'],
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
