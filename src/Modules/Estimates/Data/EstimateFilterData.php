<?php

declare(strict_types=1);

namespace Modules\Estimates\Data;

use Illuminate\Validation\Rule;
use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Enums\EstimateType;
use Shared\Application\DTOs\CatalogFilterData;
use Shared\Support\Pagination;

/**
 * The estimate list contract, shared by the list and the export.
 * `created_from` / `created_to` are calendar days in `timezone` (UTC when none).
 */
final class EstimateFilterData extends CatalogFilterData
{
    public function __construct(
        ?string $search = null,
        bool $trashed = false,
        string $sort = '-created_at',
        int $page = 1,
        int $perPage = Pagination::DEFAULT_PER_PAGE,
        public ?string $status = null,
        public ?string $type = null,
        public ?string $claim = null,
        public ?string $createdFrom = null,
        public ?string $createdTo = null,
        public ?string $timezone = null,
    ) {
        parent::__construct($search, $trashed, $sort, $page, $perPage);
    }

    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['created_at', 'updated_at', 'total'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', Rule::enum(EstimateStatus::class)],
            'type' => ['nullable', Rule::enum(EstimateType::class)],
            'claim' => ['nullable', 'uuid'],
            'created_from' => ['nullable', 'date_format:Y-m-d'],
            'created_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:created_from'],
            'timezone' => ['nullable', 'timezone:all_with_bc'],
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
        $input = parent::tableInput($query);
        // Newest first.
        $input['sort'] = $query['sort'] ?? '-created_at';

        foreach (['status', 'type', 'claim', 'created_from', 'created_to', 'timezone'] as $key) {
            $input[$key] = $nested[$key] ?? $query[$key] ?? null;
        }

        return $input;
    }
}
