<?php

declare(strict_types=1);

namespace Modules\Invoices\Data;

use Illuminate\Validation\Rule;
use Modules\Invoices\Enums\InvoiceStatus;
use Shared\Application\DTOs\CatalogFilterData;
use Shared\Support\Pagination;

/**
 * The invoice list contract, shared by the list and the export.
 * `date_from` / `date_to` bound the invoice date, both inclusive.
 */
final class InvoiceFilterData extends CatalogFilterData
{
    public function __construct(
        ?string $search = null,
        bool $trashed = false,
        string $sort = '-created_at',
        int $page = 1,
        int $perPage = Pagination::DEFAULT_PER_PAGE,
        public ?string $status = null,
        public ?string $claim = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
    ) {
        parent::__construct($search, $trashed, $sort, $page, $perPage);
    }

    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return ['created_at', 'invoice_date', 'total', 'balance_due'];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', Rule::enum(InvoiceStatus::class)],
            'claim' => ['nullable', 'uuid'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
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

        foreach (['status', 'claim', 'date_from', 'date_to'] as $key) {
            $input[$key] = $nested[$key] ?? $query[$key] ?? null;
        }

        return $input;
    }
}
