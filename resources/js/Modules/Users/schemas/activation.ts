import * as z from 'zod';
import { passwordSchema } from '@/lib/auth';

/** First-time activation: the invited user chooses a password. */
export const activateAccountSchema = z
    .object({
        password: passwordSchema,
        password_confirmation: z.string(),
    })
    .refine((values) => values.password === values.password_confirmation, {
        path: ['password_confirmation'],
        message: 'Passwords do not match.',
    });

export type ActivateAccountForm = z.infer<typeof activateAccountSchema>;
