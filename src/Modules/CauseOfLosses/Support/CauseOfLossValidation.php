<?php

declare(strict_types=1);

namespace Modules\CauseOfLosses\Support;

use Illuminate\Validation\Rule;
use Modules\CauseOfLosses\Models\CauseOfLoss;
use Shared\Domain\Enums\Severity;
use Shared\Infrastructure\Persistence\Catalog\UniqueCatalogName;
use Shared\Support\CatalogInput;

/** One definition of the write contract shared by create and update. */
final class CauseOfLossValidation
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        return CatalogInput::normalize($input, 'cause_loss_name');
    }

    /**
     * @param string|null $uuid the record being updated, excluded from the name check
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $uuid = null, bool $partial = false): array
    {
        return [
            'cause_loss_name' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'required',
                'string',
                'max:255',
                new UniqueCatalogName(CauseOfLoss::class, $uuid),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'severity' => ['sometimes', 'required', Rule::enum(Severity::class)],
        ];
    }
}
