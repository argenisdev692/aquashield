<?php

declare(strict_types=1);

namespace Modules\Claims\Data;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A person who signs for the claim. Contact data is not part of it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ClaimSignerData extends Data
{
    public function __construct(
        public string $customerUuid,
        public string $name,
        public ?string $role,
        public bool $isClaimant,
    ) {}
}
