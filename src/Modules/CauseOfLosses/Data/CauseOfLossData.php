<?php

declare(strict_types=1);

namespace Modules\CauseOfLosses\Data;

use Modules\CauseOfLosses\Models\CauseOfLoss;
use Shared\Domain\Enums\Severity;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class CauseOfLossData extends Data
{
    public function __construct(
        public string $uuid,
        public string $causeLossName,
        public ?string $description,
        public Severity $severity,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(CauseOfLoss $causeOfLoss): self
    {
        return new self(
            uuid: $causeOfLoss->uuid,
            causeLossName: $causeOfLoss->cause_loss_name,
            description: $causeOfLoss->description,
            severity: $causeOfLoss->severity,
            createdAt: $causeOfLoss->created_at?->toIso8601String(),
            updatedAt: $causeOfLoss->updated_at?->toIso8601String(),
            deletedAt: $causeOfLoss->deleted_at?->toIso8601String(),
        );
    }
}
