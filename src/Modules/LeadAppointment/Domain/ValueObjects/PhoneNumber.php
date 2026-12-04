<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Domain\ValueObjects;

use Shared\Domain\Services\UsPhoneNormalizer;

/**
 * A lead's phone number, normalised at the domain boundary. A blank value is no
 * phone at all.
 */
final readonly class PhoneNumber
{
    private function __construct(public string $value) {}

    public static function fromString(?string $raw): ?self
    {
        if ($raw === null) {
            return null;
        }

        $normalized = UsPhoneNormalizer::normalize($raw);

        return $normalized === '' ? null : new self($normalized);
    }
}
