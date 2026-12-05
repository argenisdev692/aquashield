<?php

declare(strict_types=1);

namespace Modules\ClaimStatuses\Data;

use Modules\ClaimStatuses\Models\ClaimStatus;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ClaimStatusData extends Data
{
    public function __construct(
        public string $uuid,
        public string $claimStatusName,
        public ?string $backgroundColor,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(ClaimStatus $claimStatus): self
    {
        return new self(
            uuid: $claimStatus->uuid,
            claimStatusName: $claimStatus->claim_status_name,
            backgroundColor: $claimStatus->background_color,
            createdAt: $claimStatus->created_at?->toIso8601String(),
            updatedAt: $claimStatus->updated_at?->toIso8601String(),
            deletedAt: $claimStatus->deleted_at?->toIso8601String(),
        );
    }
}
