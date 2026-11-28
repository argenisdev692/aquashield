import * as z from 'zod';

/**
 * TOTP challenge and enrolment contracts.
 *
 * Both the login challenge and the settings confirmation post a six-digit
 * authenticator code; the recovery-code transport is a separate field because
 * Fortify keys its validation error by the requested transport.
 */
export const twoFactorCodeSchema = z.object({
    code: z.string().regex(/^\d{6}$/, 'Enter the six-digit code from your authenticator app'),
});

export const recoveryCodeSchema = z.object({
    recovery_code: z.string().trim().min(1, 'Enter one of your recovery codes'),
});

/** The enrolment confirmation uses the same code shape as the challenge. */
export const twoFactorSetupCodeSchema = twoFactorCodeSchema;

export type TwoFactorCodeForm = z.infer<typeof twoFactorCodeSchema>;
export type RecoveryCodeForm = z.infer<typeof recoveryCodeSchema>;
