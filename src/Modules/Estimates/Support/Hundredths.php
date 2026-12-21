<?php

declare(strict_types=1);

namespace Modules\Estimates\Support;

/**
 * Money, quantities and percentages are all two-decimal figures, held as integer
 * hundredths (cents, basis points). This is the only conversion to and from them.
 */
final class Hundredths
{
    /**
     * For input already validated as numeric with at most two decimals. Rounding
     * removes the binary float error of a JSON number; no arithmetic is done on it.
     */
    public static function fromInput(mixed $value): int
    {
        return is_numeric($value) ? (int) round((float) $value * 100) : 0;
    }

    public static function toDecimal(int $hundredths): string
    {
        $absolute = abs($hundredths);

        return sprintf('%s%d.%02d', $hundredths < 0 ? '-' : '', intdiv($absolute, 100), $absolute % 100);
    }
}
