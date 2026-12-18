<?php

declare(strict_types=1);

namespace Shared\Domain\ValueObjects;

/**
 * A customer as another module needs to see them. It carries the internal key,
 * so it stays on the server and is never a response shape.
 */
final readonly class ContactCard
{
    public function __construct(
        public int $id,
        public string $uuid,
        public string $firstName,
        public ?string $lastName,
        public string $email,
        public ?string $cellPhone,
    ) {}
}
