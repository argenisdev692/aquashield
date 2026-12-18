<?php

declare(strict_types=1);

namespace Modules\Claims\Data;

use Modules\Claims\Models\ClaimPublicAdjuster;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ClaimPublicAdjusterData extends Data
{
    public function __construct(
        public string $uuid,
        public string $name,
        public ?string $assignedAt,
        public bool $documentReady,
    ) {}

    public static function fromModel(ClaimPublicAdjuster $assignment): self
    {
        $adjuster = $assignment->adjuster;

        return new self(
            uuid: $adjuster->uuid,
            name: trim($adjuster->first_name.' '.$adjuster->last_name),
            assignedAt: $assignment->created_at?->toIso8601String(),
            documentReady: $assignment->full_pdf_path !== null,
        );
    }
}
