<?php

declare(strict_types=1);

namespace Shared\Domain\Services;

/**
 * The one US phone rule for public intake. Ten digits become +1XXXXXXXXXX and an
 * eleven digit number starting with 1 gains the plus sign. Anything else is
 * returned trimmed, so a lead is never lost over a formatting preference.
 */
final class UsPhoneNormalizer
{
    public static function normalize(string $raw): string
    {
        $trimmed = trim($raw);
        $digits = (string) preg_replace('/\D+/', '', $trimmed);

        if (strlen($digits) === 10) {
            return '+1'.$digits;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return '+'.$digits;
        }

        return $trimmed;
    }
}
