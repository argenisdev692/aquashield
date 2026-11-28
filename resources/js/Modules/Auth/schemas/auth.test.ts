import { describe, expect, it } from 'vitest';
import { authenticatorSchema, emailCodeSchema, loginSchema, signInCodeSchema } from './login';
import { otpCodeSchema, otpEmailSchema } from './otp';
import { passkeyNameSchema } from './passkey';
import { resetPasswordSchema } from './password';
import { recoveryCodeSchema, twoFactorCodeSchema } from './twoFactor';

describe('Auth schemas', () => {
    it('accepts a password sign-in with any non-empty password', () => {
        expect(
            loginSchema.safeParse({ email: 'ada@example.com', password: 'x', remember: false })
                .success,
        ).toBe(true);
    });

    it('rejects an invalid email on every email transport', () => {
        expect(
            loginSchema.safeParse({ email: 'ada', password: 'x', remember: false }).success,
        ).toBe(false);
        expect(emailCodeSchema.safeParse({ email: 'ada' }).success).toBe(false);
        expect(authenticatorSchema.safeParse({ email: 'ada', code: '123456' }).success).toBe(false);
        expect(otpEmailSchema.safeParse({ email: 'ada' }).success).toBe(false);
    });

    it('requires exactly six digits on every code transport', () => {
        expect(signInCodeSchema.safeParse({ code: '123456' }).success).toBe(true);
        expect(signInCodeSchema.safeParse({ code: '12345' }).success).toBe(false);
        expect(twoFactorCodeSchema.safeParse({ code: '123456' }).success).toBe(true);
        expect(otpCodeSchema.safeParse({ code: '123456a' }).success).toBe(false);
    });

    it('requires a recovery code', () => {
        expect(recoveryCodeSchema.safeParse({ recovery_code: '  ' }).success).toBe(false);
        expect(recoveryCodeSchema.safeParse({ recovery_code: 'abc-def' }).success).toBe(true);
    });

    it('enforces the 8–15 password policy and the confirmation match', () => {
        const base = { token: 't', email: 'ada@example.com' };

        expect(
            resetPasswordSchema.safeParse({
                ...base,
                password: 'valid-pass',
                password_confirmation: 'valid-pass',
            }).success,
        ).toBe(true);

        expect(
            resetPasswordSchema.safeParse({
                ...base,
                password: 'short',
                password_confirmation: 'short',
            }).success,
        ).toBe(false);

        expect(
            resetPasswordSchema.safeParse({
                ...base,
                password: 'valid-pass',
                password_confirmation: 'other-pass',
            }).success,
        ).toBe(false);
    });

    it('trims and bounds a passkey name', () => {
        expect(passkeyNameSchema.safeParse({ name: '  Work laptop  ' }).success).toBe(true);
        expect(passkeyNameSchema.safeParse({ name: ' a ' }).success).toBe(false);
        expect(passkeyNameSchema.safeParse({ name: 'x'.repeat(256) }).success).toBe(false);
    });
});
