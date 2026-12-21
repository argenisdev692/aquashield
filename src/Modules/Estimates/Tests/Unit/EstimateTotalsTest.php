<?php

declare(strict_types=1);

use Modules\Estimates\Enums\EstimateStatus;
use Modules\Estimates\Support\EstimateTotals;
use Modules\Estimates\Support\Hundredths;

/** @return array{amount_minor: int, depreciation_minor: int, taxable: bool} */
function totalsLine(int $amount, int $depreciation = 0, bool $taxable = false): array
{
    return ['amount_minor' => $amount, 'depreciation_minor' => $depreciation, 'taxable' => $taxable];
}

it('converts two-decimal figures without losing a cent', function (mixed $input, int $hundredths): void {
    expect(Hundredths::fromInput($input))->toBe($hundredths);
})->with([
    ['0.29', 29], [0.29, 29], [1.15, 115], ['1000000.00', 100_000_000], [19.99, 1999], [7, 700],
]);

it('writes cents back as a two-decimal string', function (): void {
    expect(Hundredths::toDecimal(5))->toBe('0.05')
        ->and(Hundredths::toDecimal(123450))->toBe('1234.50')
        ->and(Hundredths::toDecimal(-5))->toBe('-0.05');
});

it('rounds a line half up', function (): void {
    // 0.33 × 0.50 = 0.165, 12.5 × 3.99 = 49.875
    expect(EstimateTotals::lineAmount(33, 50))->toBe(17)
        ->and(EstimateTotals::lineAmount(1250, 399))->toBe(4988);
});

it('taxes the taxable lines only, without overhead and profit', function (): void {
    $totals = EstimateTotals::of([totalsLine(10_000, 1_000, true), totalsLine(5_000)], 1000, 1000, 700);

    expect($totals->subtotal)->toBe(15_000)
        ->and($totals->overhead)->toBe(1_500)
        ->and($totals->profit)->toBe(1_500)
        ->and($totals->tax)->toBe(700)
        ->and($totals->total)->toBe(18_700)
        ->and($totals->depreciation)->toBe(1_000)
        ->and(EstimateTotals::actualCashValue($totals->total, $totals->depreciation))->toBe(17_700)
        ->and(EstimateTotals::net($totals->total, $totals->depreciation, 2_500))->toBe(15_200);
});

/**
 * The cases the form's preview (`resources/js/Modules/Estimates/schemas/totals.ts`) is tested against too:
 * a rule changed on one side only fails on the other.
 */
it('computes the shared totals cases', function (array $case): void {
    $blank = static fn (string $value): int => Hundredths::fromInput($value === '' ? 0 : $value);
    $lines = array_map(static fn (array $line): array => [
        'amount_minor' => EstimateTotals::lineAmount($blank($line['quantity']), $blank($line['unit_price'])),
        'depreciation_minor' => $blank($line['depreciation']),
        'taxable' => $line['taxable'],
    ], $case['lines']);

    $totals = EstimateTotals::of($lines, $blank($case['overhead_percent']), $blank($case['profit_percent']), $blank($case['tax_percent']));
    $deductible = $blank($case['deductible']);

    expect([
        'subtotal' => $totals->subtotal,
        'overhead' => $totals->overhead,
        'profit' => $totals->profit,
        'tax' => $totals->tax,
        'total' => $totals->total,
        'depreciation' => $totals->depreciation,
        'actualCashValue' => EstimateTotals::actualCashValue($totals->total, $totals->depreciation),
        'deductible' => $deductible,
        'net' => EstimateTotals::net($totals->total, $totals->depreciation, $deductible),
    ])->toBe($case['expected']);
})->with(function (): array {
    /** @var list<array<string, mixed>> $cases */
    $cases = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/totals.json'), true, flags: JSON_THROW_ON_ERROR);

    return array_column(array_map(static fn (array $case): array => [$case['name'], [$case]], $cases), 1, 0);
});

it('never nets below zero', function (): void {
    expect(EstimateTotals::net(1_000, 0, 5_000))->toBe(0);
});

it('lets an approved estimate become nothing else', function (): void {
    expect(array_filter(EstimateStatus::cases(), EstimateStatus::Approved->canBecome(...)))->toBe([])
        ->and(EstimateStatus::Draft->canBecome(EstimateStatus::Approved))->toBeFalse()
        ->and(EstimateStatus::Sent->canBecome(EstimateStatus::Approved))->toBeTrue();
});
