/**
 * Auth/Login — sign in page.
 *
 * One primary credential, one disclosure. The password form is the screen;
 * the passkey sits directly under the primary action as a full-width
 * secondary button — same geometry as the Google CTA — because it is the
 * strongest and fastest way in, and it also reaches the visitor through the
 * browser's autofill (WebAuthn conditional UI on the email field). The
 * emailed code is an alternative to the password, not a peer of it, so it is a
 * quiet row under the passkey.
 *
 * There is no "remember me" and no authenticator-code sign-in: the first would
 * outlive the idle timeout, the second would turn the second factor into the
 * only one.
 *
 * The email code opens as a step of the same card — its own heading, the
 * email carried across, and a back affordance — while the passkey runs in
 * place and follows the redirect the server returns. Google sits above the
 * divider because it is a different account space, not another way to use
 * this one.
 */
import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useFocusFirstInvalid, useZodForm } from '@/lib/forms';
import { ArrowLeft, ChevronRight, KeyRound, Mail } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import TextField from '@/Components/Forms/TextField';
import OtpField from '@/Components/Forms/OtpField';
import PasswordField from '@/Components/Forms/PasswordField';
import AppButton from '@/Components/Forms/AppButton';
import FormAlert from '@/Components/Forms/FormAlert';
import FormStatus from '@/Components/Forms/FormStatus';
import AuthLayout from '@/Layouts/AuthLayout';
import { useEmailCodeLogin } from '@/Modules/Auth/hooks/useEmailCodeLogin';
import { useWriteFailure } from '@/lib/inertia-errors';
import { usePasskeyLogin } from '@/Modules/Auth/hooks/usePasskeyLogin';
import { loginSchema } from '@/Modules/Auth/schemas/login';
import { otpCodeSchema, otpEmailSchema } from '@/Modules/Auth/schemas/otp';

type AuthStep = 'password' | 'email-code';

interface DemoCredentials {
    email: string;
    password: string;
    name: string;
}

interface LoginPageProps {
    /** Inertia's PageProps requires an index signature. */
    [key: string]: unknown;
    canResetPassword: boolean;
    status?: string | null;
    demoCredentials?: DemoCredentials | null;
}

const linkClass =
    'rounded-sm text-sm font-medium text-aq-accent transition-colors hover:text-aq-accent-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent motion-reduce:transition-none';

function GoogleButton() {
    return (
        <a
            href="/auth/google"
            className="flex h-11 w-full items-center justify-center gap-3 rounded-xl border border-aq-line bg-aq-elevated/40 text-sm font-semibold text-aq-ink transition-colors duration-200 hover:border-aq-line-strong hover:bg-aq-overlay/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent motion-reduce:transition-none"
        >
            <svg aria-hidden="true" viewBox="0 0 48 48" className="size-4.5 shrink-0">
                <path
                    className="fill-google-red"
                    d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"
                />
                <path
                    className="fill-google-blue"
                    d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"
                />
                <path
                    className="fill-google-yellow"
                    d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"
                />
                <path
                    className="fill-google-green"
                    d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"
                />
            </svg>
            Continue with Google
        </a>
    );
}

function BackToSignIn({ onClick }: { onClick: () => void }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="-ml-1 mb-4 inline-flex items-center gap-1.5 self-start rounded-md px-1 py-0.5 text-sm font-medium text-aq-ink-muted transition-colors hover:text-aq-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent motion-reduce:transition-none"
        >
            <ArrowLeft aria-hidden="true" className="size-4" />
            Back to sign in
        </button>
    );
}

interface MethodOptionProps {
    icon: LucideIcon;
    label: string;
    onClick: () => void;
}

/**
 * A secondary sign-in row. The icon sits in a tinted tile so the row keeps a stable leading edge and the
 * transport is recognisable before the label is read.
 */
function MethodOption({ icon: Icon, label, onClick }: MethodOptionProps) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="group flex min-h-11 w-full items-center gap-3 rounded-lg py-2 pr-2.5 pl-2 text-left text-sm font-medium text-aq-ink transition-colors hover:bg-aq-overlay/50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent motion-reduce:transition-none"
        >
            <span className="flex size-9 shrink-0 items-center justify-center rounded-lg bg-aq-accent/15 text-aq-accent">
                <Icon aria-hidden="true" className="size-4" />
            </span>
            <span className="grow">{label}</span>
            <ChevronRight
                aria-hidden="true"
                className="size-4 shrink-0 text-aq-ink-muted transition-transform group-hover:translate-x-0.5 motion-reduce:transform-none"
            />
        </button>
    );
}

export default function Login() {
    const { canResetPassword, status, demoCredentials } = usePage<LoginPageProps>().props;
    const [step, setStep] = useState<AuthStep>('password');

    /*
     * One address for every transport. The old tabs each owned their own copy,
     * so typing an email and then choosing "Email code" presented an empty
     * field and made the visitor type it twice. The value is pushed into both
     * forms on every keystroke: the active form is not the only one that
     * can submit — a step switch re-mounts a form that must already be valid.
     */
    const [email, setEmail] = useState(demoCredentials?.email ?? '');

    /* Password transport */
    const {
        form: loginForm,
        errors: loginErrors,
        submit: submitLogin,
        submitAttempts: loginSubmitAttempts,
        touch: touchLogin,
        clearError: clearLoginError,
    } = useZodForm({
        // Prefill from the server-provided demo credentials, exactly like the
        // Vue sign-in: the operator's credentials are the fastest correct path
        // into a demo environment, and an empty first paint reads as broken.
        initial: {
            email: demoCredentials?.email ?? '',
            password: demoCredentials?.password ?? '',
        },
        schema: loginSchema,
    });

    /* Email-code transport — two steps, the address lives in the session. */
    const {
        step: emailCodeStep,
        email: emailCodeEmail,
        error: emailCodeError,
        sending: emailCodeSending,
        verifying: emailCodeVerifying,
        send: sendEmailCode,
        verify: verifyEmailCode,
        reset: resetEmailCode,
        dismissError: dismissEmailCodeError,
    } = useEmailCodeLogin();

    const {
        form: emailCodeForm,
        errors: emailCodeErrors,
        submit: submitEmailCode,
        submitAttempts: emailCodeSubmitAttempts,
        touch: touchEmailCode,
        clearError: clearEmailCodeError,
    } = useZodForm({
        initial: { email: demoCredentials?.email ?? '' },
        schema: otpEmailSchema,
    });

    const {
        form: codeForm,
        errors: codeErrors,
        submit: submitCode,
        submitAttempts: codeSubmitAttempts,
        touch: touchCode,
        clearError: clearCodeError,
    } = useZodForm({
        initial: { code: '' },
        schema: otpCodeSchema,
    });

    const loginRequest = useWriteFailure();

    /* What the email-code server refuses belongs to the field on screen. */
    const emailStepError = emailCodeErrors.email ?? emailCodeError ?? undefined;
    const codeStepError = codeErrors.code ?? emailCodeError ?? undefined;

    useFocusFirstInvalid(loginSubmitAttempts, loginRequest.focusErrors(loginErrors));
    useFocusFirstInvalid(
        emailCodeSubmitAttempts,
        emailCodeStep === 'email' && emailStepError ? { email: emailStepError } : {},
    );
    useFocusFirstInvalid(
        codeSubmitAttempts,
        emailCodeStep === 'code' && codeStepError ? { code: codeStepError } : {},
    );

    /* Passkey transport — the WebAuthn ceremony lives in the module hook. */
    const passkey = usePasskeyLogin();

    /*
     * A ceremony can resolve after the visitor has left the card (browser
     * back, a code step, another tab). Only the still-mounted card may follow
     * the server's redirect; the conditional-UI effect has its own `active`
     * guard for the same reason.
     */
    const mounted = useRef(true);

    useEffect(
        () => () => {
            mounted.current = false;
        },
        [],
    );

    /*
     * Conditional UI: the passkeys registered for this device show up in the
     * email field's autofill list. Started on the password step only — on a
     * code step the browser would offer a credential the visitor is not
     * looking for — and cancelled on unmount so the pending WebAuthn request
     * dies with the component.
     *
     * The passkey button and the password form both end that request, so a
     * refused attempt starts a new round.
     */
    const [autofillRound, setAutofillRound] = useState(0);
    const restartAutofill = (): void => setAutofillRound((round) => round + 1);

    const offerAutofill = useEffectEvent(() => {
        let active = true;

        void passkey.startAutofill().then((result) => {
            if (active && result !== null) {
                router.visit(result.redirect);
            }
        });

        return () => {
            active = false;
            passkey.cancelAutofill();
        };
    });

    useEffect(() => {
        if (step !== 'password') {
            return;
        }

        return offerAutofill();
    }, [step, autofillRound]);

    const onPasskeySignIn = (): void => {
        void passkey.signIn().then((result) => {
            if (!mounted.current) {
                return;
            }

            if (result === null) {
                restartAutofill();

                return;
            }

            router.visit(result.redirect);
        });
    };

    const updateEmail = (value: string): void => {
        setEmail(value);
        loginForm.setData('email', value);
        emailCodeForm.setData('email', value);
        clearLoginError('email');
        clearEmailCodeError('email');
        dismissEmailCodeError();
    };

    const onLogin = (): void => {
        // The visitor committed to the password; an ambient passkey sheet left
        // open over the result would only be in the way.
        passkey.cancelAutofill();

        submitLogin(() =>
            loginForm.post('/login', {
                preserveScroll: true,
                onFinish: () => loginForm.reset('password'),
                ...loginRequest.handlers,
                onError: restartAutofill,
                onHttpException: (response: { status: number }) => {
                    restartAutofill();

                    return loginRequest.handlers.onHttpException(response);
                },
            }),
        );
    };

    const fillDemo = (): void => {
        if (!demoCredentials) {
            return;
        }

        updateEmail(demoCredentials.email);
        loginForm.setData('password', demoCredentials.password);
    };

    const onSendEmailCode = (): void => {
        submitEmailCode(() => {
            void sendEmailCode(emailCodeForm.data.email);
        });
    };

    const onVerifyEmailCode = (): void => {
        submitCode(() => {
            void verifyEmailCode(codeForm.data.code).then((result) => {
                if (mounted.current && result !== null) {
                    router.visit(result.redirect);
                }
            });
        });
    };

    /** Leave a code transport without losing the address. */
    const goTo = (next: AuthStep): void => {
        resetEmailCode();
        codeForm.reset('code');
        clearCodeError('code');
        clearEmailCodeError('email');
        loginRequest.clear();
        passkey.clearError();
        setStep(next);
    };

    const onUseDifferentEmail = (): void => {
        // The email field remounts with `autoFocus`, so it takes focus without
        // a manual query.
        resetEmailCode();
        codeForm.reset('code');
        clearCodeError('code');
    };

    const heading = (() => {
        if (step === 'email-code') {
            return emailCodeStep === 'email'
                ? {
                      title: 'Sign in with an email code',
                      subtitle: 'We will send a six-digit code to your inbox',
                  }
                : {
                      title: 'Check your email',
                      subtitle: `Enter the code sent to ${emailCodeEmail || email}`,
                  };
        }

        return { title: 'Sign in', subtitle: 'Access your account' };
    })();

    return (
        <AuthLayout title={heading.title} subtitle={heading.subtitle} width="md" align="start">
            <Head title="Sign in" />

            <FormStatus message={status} />

            {step === 'password' && demoCredentials ? (
                <div className="mb-4 rounded-xl border border-aq-line bg-aq-elevated/60 p-4">
                    <div className="mb-2 flex flex-col items-start gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-3">
                        <span className="text-xs font-semibold tracking-wide text-aq-ink-muted uppercase">
                            Demo credentials
                        </span>
                        <button
                            type="button"
                            onClick={fillDemo}
                            className="rounded-lg border border-aq-line px-3 py-1 text-xs font-medium whitespace-nowrap text-aq-accent transition-colors hover:bg-aq-overlay/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent motion-reduce:transition-none"
                        >
                            Fill demo credentials
                        </button>
                    </div>
                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-sm">
                        <dt className="text-aq-ink-muted">Email</dt>
                        <dd className="font-mono text-aq-ink">{demoCredentials.email}</dd>
                        <dt className="text-aq-ink-muted">Password</dt>
                        <dd className="font-mono text-aq-ink">{demoCredentials.password}</dd>
                        <dt className="text-aq-ink-muted">Name</dt>
                        <dd className="font-mono text-aq-ink">{demoCredentials.name}</dd>
                    </dl>
                </div>
            ) : null}

            {/* Google sits on the first step only: on a code step it competes
                with the field the visitor just asked for, and the back link is
                the way out. */}
            {step === 'password' ? <GoogleButton /> : null}

            {step === 'password' ? (
                <div className="my-5 flex items-center gap-3" aria-hidden="true">
                    <span className="h-px grow bg-aq-line" />
                    <span className="text-xs tracking-wide text-aq-ink-muted">or</span>
                    <span className="h-px grow bg-aq-line" />
                </div>
            ) : null}

            {step === 'password' ? (
                <>
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            onLogin();
                        }}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        {/* Refused credentials are about the attempt, not about the email field. */}
                        <FormAlert message={loginRequest.failure ?? loginForm.errors.email} />

                        <TextField
                            label="Email"
                            name="email"
                            type="email"
                            value={email}
                            onChange={updateEmail}
                            onBlur={() => touchLogin('email')}
                            error={loginForm.errors.email ? undefined : loginErrors.email}
                            // Both tokens, not just `webauthn`: adding only the
                            // passkey token would hide this field from password
                            // managers. Chrome's guidance is the space-separated
                            // pair so both autofills coexist.
                            autocomplete="username webauthn"
                            required
                            autoFocus
                        />

                        <PasswordField
                            label="Password"
                            name="password"
                            value={loginForm.data.password}
                            onChange={(value) => {
                                loginForm.setData('password', value);
                                clearLoginError('password');
                            }}
                            onBlur={() => touchLogin('password')}
                            error={loginErrors.password}
                            autocomplete="current-password"
                            required
                        />

                        {canResetPassword ? (
                            <Link href="/forgot-password" className={`self-end ${linkClass}`}>
                                Forgot password?
                            </Link>
                        ) : null}

                        <AppButton
                            type="submit"
                            shine
                            loading={loginForm.processing}
                            className="h-11 w-full"
                        >
                            Sign in
                        </AppButton>
                    </form>

                    {/* A rule, not a second form: the passkey signs into the
                        same account and opens the same session, it is just a
                        stronger credential. The button repeats the secondary
                        geometry of the Google CTA so the two alternatives read
                        as peers of each other and as subordinates of
                        "Sign in" — a bare text row made the strongest way in
                        look like a footnote. */}
                    <div className="my-5 border-t border-aq-line" aria-hidden="true" />

                    <button
                        type="button"
                        onClick={onPasskeySignIn}
                        disabled={passkey.authenticating}
                        aria-busy={passkey.authenticating || undefined}
                        className="flex h-11 w-full items-center justify-center gap-2.5 rounded-xl border border-aq-line bg-aq-elevated/40 text-sm font-semibold text-aq-ink transition-colors duration-200 hover:border-aq-line-strong hover:bg-aq-overlay/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-aq-accent disabled:cursor-wait disabled:opacity-70 motion-reduce:transition-none"
                    >
                        <KeyRound aria-hidden="true" className="size-4 shrink-0" />
                        {passkey.authenticating
                            ? 'Waiting for your passkey…'
                            : 'Sign in with a passkey'}
                    </button>

                    {passkey.error ? (
                        <p role="alert" className="mt-2 text-sm font-medium text-aq-danger-strong">
                            {passkey.error}
                        </p>
                    ) : null}

                    <div className="mt-2">
                        <MethodOption
                            icon={Mail}
                            label="Email me a sign-in code"
                            onClick={() => goTo('email-code')}
                        />
                    </div>
                </>
            ) : null}

            {step === 'email-code' && emailCodeStep === 'email' ? (
                <>
                    <BackToSignIn onClick={() => goTo('password')} />

                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            onSendEmailCode();
                        }}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        <TextField
                            label="Email"
                            name="email"
                            type="email"
                            value={email}
                            onChange={updateEmail}
                            onBlur={() => touchEmailCode('email')}
                            error={emailStepError}
                            autocomplete="username"
                            required
                            autoFocus
                        />

                        <AppButton type="submit" loading={emailCodeSending} className="w-full">
                            Send sign-in code
                        </AppButton>

                        <p className="text-xs leading-relaxed text-aq-ink-muted">
                            The code expires in two minutes. If the address is registered, it
                            arrives in a few seconds.
                        </p>
                    </form>
                </>
            ) : null}

            {step === 'email-code' && emailCodeStep === 'code' ? (
                <>
                    <BackToSignIn onClick={() => goTo('password')} />

                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            onVerifyEmailCode();
                        }}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        <OtpField
                            label="Sign-in code"
                            name="code"
                            value={codeForm.data.code}
                            onChange={(value) => {
                                codeForm.setData('code', value);
                                clearCodeError('code');
                                dismissEmailCodeError();
                            }}
                            onBlur={() => touchCode('code')}
                            error={codeStepError}
                            required
                            autoFocus
                        />

                        <AppButton type="submit" loading={emailCodeVerifying} className="w-full">
                            Verify and sign in
                        </AppButton>

                        <button type="button" onClick={onUseDifferentEmail} className={linkClass}>
                            Use a different email
                        </button>
                    </form>
                </>
            ) : null}
        </AuthLayout>
    );
}
