import { z } from 'zod';
import type { PayeeKind } from '../definitions';

/**
 * Mirrors `StoreTaxPayeeRequest` and `UpdateTaxPayeeRequest`. The company's
 * name comes from its own record, so only the other kinds are asked for one.
 */
const KINDS = ['company', 'vendor', 'individual'] as const satisfies readonly PayeeKind[];

const NAME_MAX = 255;

export const payeeSchema = z
    .object({
        kind: z.enum(KINDS),
        display_name: z.string().trim().max(NAME_MAX, `${NAME_MAX} characters maximum`),
    })
    .superRefine((values, context) => {
        if (values.kind !== 'company' && values.display_name === '') {
            context.addIssue({
                code: 'custom',
                path: ['display_name'],
                message: 'Enter the name',
            });
        }
    });

export type PayeeFormValues = z.infer<typeof payeeSchema>;

/** The company can only be added once; the form starts on the next kind. */
export const newPayee = (companyExists: boolean): PayeeFormValues => ({
    kind: companyExists ? 'vendor' : 'company',
    display_name: '',
});

export const renameSchema = z.object({
    display_name: z
        .string()
        .trim()
        .min(1, 'Enter the name')
        .max(NAME_MAX, `${NAME_MAX} characters maximum`),
});

export type RenameFormValues = z.infer<typeof renameSchema>;
