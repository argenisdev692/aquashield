import { z } from 'zod';
import type { LlcClassification, TaxClassification, TinType, W9Form } from '../definitions';

/**
 * Mirrors `Modules\TaxDocuments\Http\Requests\W9DraftRequest`. Every field is
 * optional until the form is signed, so this only catches the obvious mistakes;
 * the server is authoritative, and what signing needs is checked there too.
 */
const CLASSIFICATIONS = [
    'individual',
    'c_corporation',
    's_corporation',
    'partnership',
    'trust_estate',
    'llc',
    'other',
] as const satisfies readonly TaxClassification[];

const LLC_CODES = ['C', 'S', 'P'] as const satisfies readonly LlcClassification[];

const TIN_TYPES = ['ssn', 'ein'] as const satisfies readonly TinType[];

const text = (max: number) => z.string().trim().max(max, `${max} characters maximum`);

/**
 * What the form does with the taxpayer number. The server never sends it back,
 * so an existing one cannot be shown or edited, only kept or replaced.
 *
 * - `keep`: a number is stored and stays. Nothing about it is sent.
 * - `replace`: a number is stored and the user is typing another.
 * - `optional`: none is stored; a draft may stay without one until it is signed.
 */
export type NumberMode = 'keep' | 'replace' | 'optional';

export const w9Schema = z
    .object({
        name: text(255),
        business_name: text(255),
        tax_classification: z.union([z.enum(CLASSIFICATIONS), z.literal('')]),
        llc_classification: z.union([z.enum(LLC_CODES), z.literal('')]),
        other_classification: text(255),
        has_foreign_partners: z.boolean(),
        exempt_payee_code: text(10),
        fatca_code: text(10),
        address: text(255),
        address_2: text(255),
        city: text(255),
        state: z
            .string()
            .trim()
            .refine((value) => value === '' || /^[A-Za-z]{2}$/.test(value), {
                error: 'Use the two-letter state code',
            }),
        zip_code: z
            .string()
            .trim()
            .refine((value) => value === '' || /^\d{5}(-\d{4})?$/.test(value), {
                error: 'Use 12345 or 12345-6789',
            }),
        requester_name_address: text(500),
        account_numbers: text(255),
        number_mode: z.enum(['keep', 'replace', 'optional']),
        tin_type: z.union([z.enum(TIN_TYPES), z.literal('')]),
        tin: z.string(),
        backup_withholding: z.boolean(),
    })
    .superRefine((values, context) => {
        if (values.number_mode === 'keep') {
            return;
        }

        const typed = values.tin_type !== '' || values.tin.trim() !== '';

        // The type and the number travel together: one without the other is refused.
        if (values.number_mode === 'optional' && !typed) {
            return;
        }

        if (values.tin_type === '') {
            context.addIssue({
                code: 'custom',
                path: ['tin_type'],
                message: 'Choose the type of number',
            });
        }

        if (values.tin.replace(/\D/g, '').length !== 9) {
            context.addIssue({
                code: 'custom',
                path: ['tin'],
                message: 'Enter the nine digits of the number',
            });
        }
    });

export type W9FormValues = z.infer<typeof w9Schema>;

/** Form values for a new draft, or for the one being edited. `source` is the form it starts from. */
export function w9Form(source?: W9Form | null): W9FormValues {
    return {
        name: source?.name ?? '',
        business_name: source?.business_name ?? '',
        tax_classification: source?.tax_classification ?? '',
        llc_classification: asLlcCode(source?.llc_classification ?? null),
        other_classification: source?.other_classification ?? '',
        has_foreign_partners: source?.has_foreign_partners ?? false,
        exempt_payee_code: source?.exempt_payee_code ?? '',
        fatca_code: source?.fatca_code ?? '',
        address: source?.address ?? '',
        address_2: source?.address_2 ?? '',
        city: source?.city ?? '',
        state: source?.state ?? '',
        zip_code: source?.zip_code ?? '',
        requester_name_address: source?.requester_name_address ?? '',
        account_numbers: source?.account_numbers ?? '',
        number_mode: (source?.masked_tin ?? null) === null ? 'optional' : 'keep',
        tin_type: source?.tin_type ?? '',
        tin: '',
        backup_withholding: source?.backup_withholding ?? false,
    };
}

function asLlcCode(value: string | null): LlcClassification | '' {
    return LLC_CODES.find((code) => code === value) ?? '';
}

/**
 * What goes to the server. The mode is the screen's own; the number is sent
 * only when one was typed, and a kept one is never mentioned, so the stored
 * number stays as it is.
 */
export function w9Payload(values: W9FormValues): Record<string, string | boolean | null> {
    const { number_mode: mode, tin, tin_type: tinType, ...fields } = values;
    const sendsNumber = mode !== 'keep' && tin.trim() !== '' && tinType !== '';

    return {
        ...fields,
        ...(sendsNumber ? { tin_type: tinType, tin } : {}),
    };
}
