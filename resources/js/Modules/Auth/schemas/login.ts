import * as z from 'zod';

/**
 * Password sign-in contract. The email-code transport has its own, in `otp.ts`.
 *
 * The password schema deliberately does not mirror the 8–15 creation policy:
 * an account whose password predates the policy must still be able to sign in.
 * The server is the authority on the credential.
 */
export const loginSchema = z.object({
    email: z.email('Enter a valid email address'),
    password: z.string().min(1, 'Enter your password'),
});

export type LoginForm = z.infer<typeof loginSchema>;
