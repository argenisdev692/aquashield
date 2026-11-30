<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\DTOs;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class SocialMediaExportData extends Data
{
    public function __construct(
        public string $uuid,
        public string $status,
        public ?string $downloadUrl,
        public ?string $error,
        public string $createdAt,
        public ?string $expiresAt,
    ) {}
}
