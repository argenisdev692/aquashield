<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class PublicPostFilterData extends Data
{
    public function __construct(
        public ?string $search = null,
        public ?string $categoryUuid = null,
        public string $sort = 'latest',
    ) {}

    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'category_uuid' => ['nullable', 'uuid'],
            'sort' => ['sometimes', 'required', 'string', 'in:latest,oldest,title'],
        ];
    }
}
