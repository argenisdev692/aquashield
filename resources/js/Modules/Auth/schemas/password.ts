import * as z from 'zod';
import { passwordSchema } from '@/lib/auth';

/**
 * Password-adjacent auth forms.
 *
 * Reset and update use the creation policy from `lib/auth`; the gates and the
 * forgot-password request intentionally do not (an existing credential or an
 * e-mail address is all they need).
 */
export const passwordGateSchema = z.object({
    password: z.string().min(1, 'Enter your current password'),
});

export const confirmPasswordSchema = z.object({
    password: z.string().min(1, 'Enter your password'),
});

export const forgotPasswordSchema = z.object({
    email: z.email('Enter a valid email address'),
});

export const resetPasswordSchema = z
    .object({
        token: z.string().min(1),
        email: z.email('Enter a valid email address'),
        password: passwordSchema,
        password_confirmation: z.string(),
    })
    .refine((values) => values.password === values.password_confirmation, {
        path: ['password_confirmation'],
        message: 'Passwords do not match',
    });

export type PasswordGateForm = z.infer<typeof passwordGateSchema>;
export type ConfirmPasswordForm = z.infer<typeof confirmPasswordSchema>;
export type ForgotPasswordForm = z.infer<typeof forgotPasswordSchema>;
export type ResetPasswordForm = z.infer<typeof resetPasswordSchema>;
