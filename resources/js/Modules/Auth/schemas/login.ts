import * as z from 'zod';

/**
 * Sign-in form contracts.
 *
 * The password schema deliberately does not mirror the 8–15 creation policy:
 * an account whose password predates the policy must still be able to sign in.
 * The server is the authority on the credential.
 */
export const loginSchema = z.object({
    email: z.email('Enter a valid email address'),
    password: z.string().min(1, 'Enter your password'),
    remember: z.boolean(),
});

export const emailCodeSchema = z.object({
    email: z.email('Enter a valid email address'),
});

export const signInCodeSchema = z.object({
    code: z.string().regex(/^\d{6}$/, 'Enter the 6-digit code'),
});

export const authenticatorSchema = z.object({
    email: z.email('Enter a valid email address'),
    code: z.string().regex(/^\d{6}$/, 'Enter the 6-digit code from your authenticator app'),
});

export type LoginForm = z.infer<typeof loginSchema>;
export type EmailCodeForm = z.infer<typeof emailCodeSchema>;
export type SignInCodeForm = z.infer<typeof signInCodeSchema>;
export type AuthenticatorForm = z.infer<typeof authenticatorSchema>;
