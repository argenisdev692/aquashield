/**
 * The preview of an estimate's totals while it is typed. It mirrors
 * `Modules\Estimates\Support\EstimateTotals`: integer cents, rates in basis
 * points, rounding half up. The server computes the figures that are stored.
 */

export interface TotalsLine {
    quantity: string;
    unit_price: string;
    depreciation: string;
    taxable: boolean;
}

export interface TotalsRates {
    overhead_percent: string;
    profit_percent: string;
    tax_percent: string;
    deductible: string;
}

export interface Totals {
    subtotal: number;
    overhead: number;
    profit: number;
    tax: number;
    total: number;
    depreciation: number;
    actualCashValue: number;
    deductible: number;
    net: number;
}

const DECIMAL = /^(\d*)(?:\.(\d{0,2}))?$/;

/** "12.5" is 1250. Anything that is not a plain two-decimal number counts as zero. */
export function hundredths(value: string): number {
    const match = DECIMAL.exec(value.trim());

    if (match === null) {
        return 0;
    }

    return Number(match[1] || '0') * 100 + Number((match[2] ?? '').padEnd(2, '0'));
}

export const lineAmount = (line: Pick<TotalsLine, 'quantity' | 'unit_price'>): number =>
    Math.floor((hundredths(line.quantity) * hundredths(line.unit_price) + 50) / 100);

const rate = (cents: number, percent: string): number =>
    Math.floor((cents * hundredths(percent) + 5000) / 10000);

export function previewTotals(lines: readonly TotalsLine[], rates: TotalsRates): Totals {
    let subtotal = 0;
    let taxable = 0;
    let depreciation = 0;

    for (const line of lines) {
        const amount = lineAmount(line);
        subtotal += amount;
        depreciation += hundredths(line.depreciation);
        taxable += line.taxable ? amount : 0;
    }

    const overhead = rate(subtotal, rates.overhead_percent);
    const profit = rate(subtotal, rates.profit_percent);
    const tax = rate(taxable, rates.tax_percent);
    const total = subtotal + overhead + profit + tax;
    const deductible = hundredths(rates.deductible);

    return {
        subtotal,
        overhead,
        profit,
        tax,
        total,
        depreciation,
        actualCashValue: total - depreciation,
        deductible,
        net: Math.max(0, total - depreciation - deductible),
    };
}
