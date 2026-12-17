<?php

declare(strict_types=1);

namespace Shared\Domain\Services;

/**
 * The one phone rule for intake. A number typed with `+` already names its
 * country, so only its punctuation goes. Without the `+`, ten digits are a US
 * number (+1XXXXXXXXXX) and eleven starting with 1 gain the sign. Anything else
 * is returned trimmed, so a lead is never lost over a formatting preference.
 */
final class UsPhoneNormalizer
{
    public static function normalize(string $raw): string
    {
        $trimmed = trim($raw);

        if (str_starts_with($trimmed, '+')) {
            return self::compact($trimmed);
        }

        $digits = (string) preg_replace('/\D+/', '', $trimmed);

        if (strlen($digits) === 10) {
            return '+1'.$digits;
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            return '+'.$digits;
        }

        return $trimmed;
    }

    private static function compact(string $number): string
    {
        // Letters (an extension, say) are for validation to judge, never folded into the number.
        if (preg_match('/^\+[\d\s().-]+$/', $number) !== 1) {
            return $number;
        }

        // "+44 (0)20 …" shows the domestic trunk zero, which is not dialled from abroad.
        $digits = (string) preg_replace('/\D+/', '', str_replace('(0)', '', $number));
        $length = strlen($digits);
        $complete = str_starts_with($digits, '1') ? $length === 11 : $length >= 8 && $length <= 15;

        return $complete ? '+'.$digits : $number;
    }
}
