<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Data;

use Illuminate\Validation\Rule;
use Modules\TaxDocuments\Enums\PayeeKind;
use Shared\Support\Pagination;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The payee list contract: part of the name, the kind and the page. */
#[MapName(SnakeCaseMapper::class)]
final class TaxPayeeFilterData extends Data
{
    public function __construct(
        public ?string $search = null,
        public ?PayeeKind $kind = null,
        public int $page = 1,
        public int $perPage = Pagination::DEFAULT_PER_PAGE,
    ) {}

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', Rule::enum(PayeeKind::class)],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Pagination::MAX_PAGE],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.Pagination::MAX_PER_PAGE],
        ];
    }
}
