import * as z from 'zod';

/**
 * Server-driven email one-time-code flow (`/login/otp`).
 *
 * The address lives in the session between the send and verify steps, so the
 * verify form carries only the code.
 */
export const otpEmailSchema = z.object({
    email: z.email('Enter a valid email address'),
});

export const otpCodeSchema = z.object({
    code: z.string().regex(/^\d{6}$/, 'Enter the six-digit code from the email'),
});

export type OtpEmailForm = z.infer<typeof otpEmailSchema>;
export type OtpCodeForm = z.infer<typeof otpCodeSchema>;
