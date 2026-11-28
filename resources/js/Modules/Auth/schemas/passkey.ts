import * as z from 'zod';

/** The label a user sees in the passkey list; only a UI-facing name. */
export const passkeyNameSchema = z.object({
    name: z
        .string()
        .trim()
        .min(2, 'Give this passkey a name')
        .max(255, 'Keep the name under 255 characters'),
});

export type PasskeyNameForm = z.infer<typeof passkeyNameSchema>;
