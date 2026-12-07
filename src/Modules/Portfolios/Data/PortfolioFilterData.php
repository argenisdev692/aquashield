<?php

declare(strict_types=1);

namespace Modules\Portfolios\Data;

use Illuminate\Validation\Rule;
use Modules\Portfolios\Enums\PortfolioStatus;
use Shared\Application\DTOs\CatalogFilterData;
use Shared\Support\Pagination;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The catalogue list contract plus status, project type and a creation date range. */
#[MapInputName(SnakeCaseMapper::class)]
final class PortfolioFilterData extends CatalogFilterData
{
    public function __construct(
        ?string $search = null,
        bool $trashed = false,
        string $sort = '',
        int $page = 1,
        int $perPage = Pagination::DEFAULT_PER_PAGE,
        public ?string $status = null,
        public ?string $projectType = null,
        public ?string $createdFrom = null,
        public ?string $createdTo = null,
    ) {
        parent::__construct($search, $trashed, $sort, $page, $perPage);
    }

    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['title', 'status', 'created_at', 'updated_at'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', Rule::enum(PortfolioStatus::class)],
            'project_type' => ['nullable', 'uuid'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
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

        return [
            ...parent::tableInput($query),
            'status' => $nested['status'] ?? $query['status'] ?? null,
            'project_type' => $nested['project_type'] ?? $query['project_type'] ?? null,
            'created_from' => $nested['created_from'] ?? $query['created_from'] ?? null,
            'created_to' => $nested['created_to'] ?? $query['created_to'] ?? null,
        ];
    }
}
