<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Application\Dtos;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One line of the header menu: a name and when it arrived, no contact details. */
#[MapOutputName(SnakeCaseMapper::class)]
final class NewLeadPreviewData extends Data
{
    public function __construct(
        public string $uuid,
        public string $fullName,
        public ?string $createdAt,
    ) {}
}
