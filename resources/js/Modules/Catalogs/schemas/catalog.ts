import { z } from 'zod';
import { emailSchema } from '@/lib/email';
import type { CatalogDefinition, CatalogField, CatalogRecord } from '../definitions';

export type CatalogForm = Record<string, string>;

/** Mirrors `Shared\Support\CatalogInput::phoneRules()`. */
const PHONE_PATTERN = /^(?=(?:\D*\d){7})\+?[0-9\s().-]{7,20}$/;

const isHttpUrl = (value: string): boolean => {
    try {
        return ['http:', 'https:'].includes(new URL(value).protocol);
    } catch {
        return false;
    }
};

const bounded = (max: number) => z.string().trim().max(max, `${max} characters maximum`);

function fieldSchema(field: CatalogField): z.ZodType<string> {
    switch (field.kind) {
        case 'select':
            return z
                .string()
                .refine(
                    (value) => field.options?.some((option) => option.value === value) === true,
                    `Choose a ${field.label.toLowerCase()}`,
                );
        case 'date':
            return z.string();
        case 'phone':
            // The catalogue seeds hold numbers libphonenumber rejects, so the
            // client checks exactly what the server checks.
            return bounded(field.maxLength ?? 20).refine(
                (value) => value === '' || PHONE_PATTERN.test(value),
                'Enter a phone number with at least 7 digits',
            );
        case 'email':
            return bounded(field.maxLength ?? 255).refine(
                (value) => value === '' || emailSchema.safeParse(value).success,
                'Enter a valid email address',
            );
        case 'url':
            return bounded(field.maxLength ?? 255).refine(
                (value) => value === '' || isHttpUrl(value),
                'Enter a full address starting with http:// or https://',
            );
        default:
            return bounded(field.maxLength ?? 255).refine(
                (value) =>
                    value === '' || field.pattern === undefined || field.pattern.regex.test(value),
                field.pattern?.message ?? '',
            );
    }
}

export function catalogSchema(catalog: CatalogDefinition) {
    const shape: Record<string, z.ZodType<string>> = {
        [catalog.nameKey]: z
            .string()
            .trim()
            .min(1, `Enter the ${catalog.nameLabel.toLowerCase()}`)
            .max(255, '255 characters maximum'),
    };

    for (const field of catalog.fields) {
        shape[field.key] = fieldSchema(field);
    }

    return z.object(shape).superRefine((values, context) => {
        // `MortgageCompanyValidation::requireSource`.
        if ('verified_at' in values && values.verified_at !== '' && values.source_url === '') {
            context.addIssue({
                code: 'custom',
                path: ['verified_at'],
                message: 'Add the source URL before marking the contact as verified.',
            });
        }
    });
}

/** Form values for a new record, or for the one being edited. */
export function catalogForm(catalog: CatalogDefinition, record?: CatalogRecord): CatalogForm {
    const values: CatalogForm = { [catalog.nameKey]: record?.[catalog.nameKey] ?? '' };

    for (const field of catalog.fields) {
        const empty = field.options?.[0]?.value ?? '';
        values[field.key] = record?.[field.key] ?? empty;
    }

    return values;
}
