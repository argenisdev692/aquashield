<?php

declare(strict_types=1);

namespace Modules\Post\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One selectable writing provider in the staff AI panel.
 *
 * `model` is the configuration-pinned model id for the provider, never a value
 * the browser can edit. `reservedForEvaluation` marks the provider the
 * independent judge runs on: choosing it as the writer would collapse the
 * separation between writing and review, so the UI disables it and the request
 * validation rejects it.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class PostAiProviderOptionData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
        public string $model,
        public bool $isDefault,
        public bool $configured,
        public bool $reservedForEvaluation,
    ) {}
}
