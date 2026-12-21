<?php

declare(strict_types=1);

namespace Modules\Estimates\Support;

/**
 * The money rules of an estimate, in cents, rounding half up:
 *
 *  - line amount = quantity × unit price
 *  - overhead and profit = their rate of the subtotal, each
 *  - tax = its rate of the taxable lines only, without overhead and profit
 *  - total (RCV) = subtotal + overhead + profit + tax
 *  - actual cash value = total − the depreciation of the lines
 *  - net = actual cash value − deductible, never below zero
 */
final readonly class EstimateTotals
{
    private function __construct(
        public int $subtotal,
        public int $overhead,
        public int $profit,
        public int $tax,
        public int $total,
        public int $depreciation,
    ) {}

    /** @param int $quantity in hundredths; `$unitPrice` in cents */
    public static function lineAmount(int $quantity, int $unitPrice): int
    {
        return intdiv($quantity * $unitPrice + 50, 100);
    }

    /** @param list<array{amount_minor: int, depreciation_minor: int, taxable: bool}> $lines */
    public static function of(array $lines, int $overheadBps, int $profitBps, int $taxBps): self
    {
        $subtotal = $taxable = $depreciation = 0;

        foreach ($lines as $line) {
            $subtotal += $line['amount_minor'];
            $depreciation += $line['depreciation_minor'];
            $taxable += $line['taxable'] ? $line['amount_minor'] : 0;
        }

        $overhead = self::rate($subtotal, $overheadBps);
        $profit = self::rate($subtotal, $profitBps);
        $tax = self::rate($taxable, $taxBps);

        return new self($subtotal, $overhead, $profit, $tax, $subtotal + $overhead + $profit + $tax, $depreciation);
    }

    public static function actualCashValue(int $total, int $depreciation): int
    {
        return $total - $depreciation;
    }

    public static function net(int $total, int $depreciation, int $deductible): int
    {
        return max(0, self::actualCashValue($total, $depreciation) - $deductible);
    }

    private static function rate(int $amount, int $basisPoints): int
    {
        return intdiv($amount * $basisPoints + 5_000, 10_000);
    }
}
