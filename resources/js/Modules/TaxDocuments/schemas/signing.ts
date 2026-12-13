import { z } from 'zod';
import { todayIso } from '@/lib/date';

/**
 * Mirrors `SignW9Request` (the drawing and the acceptance) and
 * `UploadSignedW9Request` (the scan of a paper signature). The server checks
 * what the file and the picture really are; this only catches the obvious
 * before up to 10 MB leaves the browser.
 */
export const SCAN_MAX_MB = 10;

/** `SignW9Request`: far above a drawn signature, below what the server decodes. */
export const SIGNATURE_MAX_CHARS = 300_000;

/** The month Rev. March 2024 was issued: no form of it was signed earlier. */
const FORM_ISSUED_ON = '2024-03-01';

const SCAN_TYPE_MESSAGE = 'Choose the scanned PDF';

const scanFile = z
    .instanceof(File, { error: SCAN_TYPE_MESSAGE })
    .refine((file) => file.name.toLowerCase().endsWith('.pdf'), { error: SCAN_TYPE_MESSAGE })
    .refine((file) => file.size <= SCAN_MAX_MB * 1024 * 1024, {
        error: `The file must be ${SCAN_MAX_MB} MB or smaller`,
    });

export const signedCopySchema = z.object({
    // `: boolean` keeps the field `File | null`; without it TypeScript infers a predicate and narrows it.
    file: z.nullable(scanFile).refine((file): boolean => file !== null, {
        error: SCAN_TYPE_MESSAGE,
    }),
    signed_by_name: z.string().trim().min(1, 'Enter who signed').max(255, '255 characters maximum'),
    signed_on: z
        .string()
        .refine((value) => /^\d{4}-\d{2}-\d{2}$/.test(value), { error: 'Enter the date signed' }),
});

/**
 * The same schema with the rules the server also holds: the date on the paper
 * cannot be before the form was issued, nor a day that has not arrived in the
 * company's zone, which is the one the server counts days in
 * (`config/tax-documents.php`, sent with the page).
 */
export const signedCopySchemaFor = (timeZone: string) =>
    signedCopySchema.extend({
        signed_on: signedCopySchema.shape.signed_on
            .refine((value) => !/^\d{4}-\d{2}-\d{2}$/.test(value) || value >= FORM_ISSUED_ON, {
                error: 'This form was issued in March 2024. Check the date signed.',
            })
            .refine((value) => !/^\d{4}-\d{2}-\d{2}$/.test(value) || value <= todayIso(timeZone), {
                error: 'The date signed cannot be in the future',
            }),
    });

export type SignedCopyValues = z.infer<typeof signedCopySchema>;

export const newSignedCopy = (): SignedCopyValues => ({
    file: null,
    signed_by_name: '',
    signed_on: '',
});

export const signingSchema = z.object({
    signature_image: z
        .nullable(z.string())
        .refine((value) => value !== null && value !== '', { error: 'Draw your signature' })
        .refine((value) => value === null || value.length <= SIGNATURE_MAX_CHARS, {
            error: 'The drawing is too large. Clear it and sign again.',
        }),
    certification: z.boolean().refine((accepted) => accepted, {
        error: 'Accept the certification to sign',
    }),
});

export type SigningValues = z.infer<typeof signingSchema>;

/**
 * Only what the signer does. The hashes of the wording and the draft are not
 * form state: they are read from the page when the form is sent.
 */
export const newSigning = (): SigningValues => ({
    signature_image: null,
    certification: false,
});
