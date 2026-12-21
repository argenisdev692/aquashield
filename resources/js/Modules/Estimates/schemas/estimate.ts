import { z } from 'zod';
import { hundredths, lineAmount } from './totals';

/**
 * Mirrors `Modules\Estimates\Support\EstimateValidation`; the server stays
 * authoritative. Amounts stay strings end to end: a float would round them.
 */
export const MAX_ITEMS = 300;

/** What one printed estimate can hold: `Estimate::MAX_DESCRIPTION_CHARS`. */
export const MAX_DESCRIPTION_CHARS = 100_000;

const DECIMAL = /^(\d+(\.\d{1,2})?|\.\d{1,2})$/;

const bounded = (max: number) => z.string().trim().max(max, `${max} characters maximum`);

/** Blank means zero; otherwise a number from 0 to `max`, up to two decimals. */
const amount = (max: number, message: string) =>
    z
        .string()
        .trim()
        .refine((value) => value === '' || (DECIMAL.test(value) && Number(value) <= max), message);

const percent = amount(100, 'Enter a percentage from 0 to 100, with up to two decimals');
const money = amount(99999999.99, 'Enter an amount with up to two decimals and no commas');

const lineSchema = z
    .object({
        /** The row's identity in the form; it is not sent. */
        key: z.string(),
        product_uuid: z.string().nullable(),
        section: bounded(100),
        name: bounded(255).min(1, 'Enter the item name'),
        description: bounded(2000),
        unit: bounded(20).min(1, 'Enter the unit'),
        quantity: z
            .string()
            .trim()
            .refine(
                (value) => DECIMAL.test(value) && Number(value) > 0 && Number(value) <= 1_000_000,
                'Enter a quantity above 0, up to two decimals',
            ),
        unit_price: z
            .string()
            .trim()
            .refine(
                (value) => DECIMAL.test(value) && Number(value) <= 1_000_000,
                'Enter a price from 0 to 1,000,000, up to two decimals',
            ),
        depreciation: money,
        taxable: z.boolean(),
    })
    .refine((line) => hundredths(line.depreciation) <= lineAmount(line), {
        path: ['depreciation'],
        message: 'Depreciation cannot exceed the line amount',
    });

export const estimateSchema = z.object({
    claim_uuid: z.string().min(1, 'Choose a claim'),
    type: z.string().min(1, 'Choose a type'),
    notes: bounded(5000),
    overhead_percent: percent,
    profit_percent: percent,
    tax_percent: percent,
    deductible: money,
    items: z
        .array(lineSchema)
        .max(MAX_ITEMS, `An estimate holds up to ${MAX_ITEMS} lines`)
        .refine(
            (lines) =>
                lines.reduce((sum, line) => sum + [...line.description].length, 0) <=
                MAX_DESCRIPTION_CHARS,
            `The descriptions add up to over ${MAX_DESCRIPTION_CHARS.toLocaleString('en-US')} characters. Shorten some so the estimate can be printed.`,
        ),
});

export type EstimateFormData = z.infer<typeof estimateSchema>;

export type EstimateLine = EstimateFormData['items'][number];

type Detail = Modules.Estimates.Data.EstimateDetailData;
type Product = Modules.Estimates.Data.EstimateProductOptionData;

/** "10.00" reads as "10" in an input. */
const trimZeros = (value: string): string => value.replace(/\.00$/, '');

export const blankLine = (key: string, section = ''): EstimateLine => ({
    key,
    product_uuid: null,
    section,
    name: '',
    description: '',
    unit: '',
    quantity: '1',
    unit_price: '',
    depreciation: '',
    taxable: false,
});

/** A line keeps its own copy of the price list entry. */
export const productLine = (key: string, product: Product, section = ''): EstimateLine => ({
    ...blankLine(key, section),
    product_uuid: product.uuid,
    name: product.name,
    description: product.description?.slice(0, 2000) ?? '',
    unit: product.unit?.slice(0, 20) ?? '',
    unit_price: product.price ?? '',
});

export interface EstimateFormSource {
    /** The draft being edited. */
    estimate?: Detail;
    /** The approved estimate being supplemented: its type and rates carry over. */
    parent?: Detail | null;
    claimUuid?: string;
}

export function estimateForm({
    estimate,
    parent,
    claimUuid,
}: EstimateFormSource): EstimateFormData {
    const source = estimate ?? parent ?? null;

    return {
        claim_uuid: source?.summary.claim_uuid ?? claimUuid ?? '',
        type: source?.summary.type ?? '',
        notes: estimate?.notes ?? '',
        overhead_percent: trimZeros(source?.overhead_percent ?? '0'),
        profit_percent: trimZeros(source?.profit_percent ?? '0'),
        tax_percent: trimZeros(source?.tax_percent ?? '0'),
        deductible: trimZeros(estimate?.deductible ?? '0'),
        items:
            estimate?.items.map((item) => ({
                key: item.uuid,
                product_uuid: item.product_uuid,
                section: item.section ?? '',
                name: item.name,
                description: item.description ?? '',
                unit: item.unit,
                quantity: trimZeros(item.quantity),
                unit_price: item.unit_price,
                depreciation: Number(item.depreciation) === 0 ? '' : item.depreciation,
                taxable: item.taxable,
            })) ?? [],
    };
}

const orZero = (value: string): string => (value.trim() === '' ? '0' : value.trim());

export interface PayloadContext {
    estimate?: Detail;
    parentUuid?: string;
}

/**
 * The request body. A blank amount is zero, the claim of an existing draft
 * cannot change, and a supplement has no deductible of its own.
 */
export function estimatePayload(data: EstimateFormData, { estimate, parentUuid }: PayloadContext) {
    const supplement = parentUuid !== undefined || (estimate?.summary.parent_uuid ?? null) !== null;
    const target =
        estimate === undefined
            ? { claim_uuid: data.claim_uuid, parent_uuid: parentUuid ?? null }
            : { updated_at: estimate.summary.updated_at };

    return {
        ...target,
        type: data.type,
        notes: data.notes,
        overhead_percent: orZero(data.overhead_percent),
        profit_percent: orZero(data.profit_percent),
        tax_percent: orZero(data.tax_percent),
        ...(!supplement && { deductible: orZero(data.deductible) }),
        items: data.items.map((line) => ({
            product_uuid: line.product_uuid,
            section: line.section,
            name: line.name,
            description: line.description,
            unit: line.unit,
            quantity: line.quantity,
            unit_price: line.unit_price,
            depreciation: orZero(line.depreciation),
            taxable: line.taxable,
        })),
    };
}
