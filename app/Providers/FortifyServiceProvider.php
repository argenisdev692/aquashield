<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Auth\RecordFailedLoginAction;
use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\NeutralPasswordResetFailureResponse;
use App\Http\Responses\NeutralPasswordResetLinkResponse;
use App\Models\User;
use App\Support\AccountAccess;
use App\Support\AccountLockout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkeys;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, NeutralPasswordResetLinkResponse::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, NeutralPasswordResetLinkResponse::class);
        $this->app->bind(FailedPasswordResetResponse::class, NeutralPasswordResetFailureResponse::class);

        /*
         * Password sign-in is the only transport where Fortify owns the
         * credential check, so this is where the verified-email gate belongs.
         * Returning null preserves Fortify's normal `auth.failed` path and its
         * Failed event; an unverified account gets a dedicated 422 on `email`,
         * which the login screen renders as an alert.
         */
        Fortify::authenticateUsing(function (Request $request): ?User {
            $email = Str::lower((string) $request->input('email'));
            $user = User::query()->where('email', $email)->first();

            if (! $user instanceof User) {
                return null;
            }

            $matches = Hash::check((string) $request->input('password'), (string) $user->password);

            /*
             * A locked account rejects even the correct credential for the rest
             * of the hour, with the same answer as a wrong one: a distinct
             * message would confirm the address exists. The owner learns of the
             * lock from the alert e-mail. Separate from the route limiter, which
             * bounds a burst; this bounds the account.
             */
            if (AccountLockout::active($user)) {
                return null;
            }

            if (! $matches) {
                app(RecordFailedLoginAction::class)->execute($user);

                return null;
            }

            // Past this point Fortify never fires `Failed`, so a refusal is
            // recorded here.
            if (! $user->hasVerifiedEmail() || ! $user->status->canSignIn()) {
                event(new Failed('web', $user, ['email' => $email]));
            }

            if (! $user->hasVerifiedEmail()) {
                throw ValidationException::withMessages([
                    'email' => __('Your email address is not verified. Check your inbox for the verification link, then sign in again.'),
                ]);
            }

            AccountAccess::assertCanSignIn($user);

            return $user;
        });

        Fortify::loginView(fn () => inertia('Auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => session('status'),
            // Local convenience only. The password lives in .env (never in
            // source); when it is absent the demo block is not rendered.
            'demoCredentials' => app()->isLocal() && config('seed.user_password') ? [
                'email' => 'demo@aquashield.test',
                'password' => config('seed.user_password'),
                'name' => 'AquaShield Demo',
            ] : null,
        ]));
        Fortify::requestPasswordResetLinkView(fn () => inertia('Auth/ForgotPassword', [
            'status' => session('status'),
        ]));
        Fortify::resetPasswordView(fn (Request $request) => inertia('Auth/ResetPassword', [
            'email' => $request->input('email'),
            'token' => $request->route('token'),
        ]));
        Fortify::verifyEmailView(function (Request $request) {
            $user = $request->user();

            return inertia('Auth/VerifyEmail', [
                'status' => session('status'),
                'email' => $user instanceof User ? $user->email : null,
            ]);
        });
        Fortify::confirmPasswordView(fn () => inertia('Auth/ConfirmPassword'));
        Fortify::twoFactorChallengeView(fn () => inertia('Auth/TwoFactorChallenge'));

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return [
                Limit::perMinute(5)->by($throttleKey),
                // The per-account budget alone lets an attacker vary the
                // submitted email and write an `auth.failed` audit row per
                // address. A per-IP ceiling bounds that traffic.
                Limit::perMinute(20)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // Keyed by caller only: the credential id is client input, so keying on
        // it would hand every guess a fresh bucket.
        RateLimiter::for('passkeys', static fn (Request $request): Limit => Limit::perMinute(10)->by(
            $request->session()->getId().'|'.$request->ip()
        ));

        /*
         * `laravel/passkeys` defaults the post-ceremony redirect to "/", which
         * is the marketing entry, not the workspace. The rest of the package
         * config is left at its defaults: relying party and allowed origin are
         * derived from APP_URL, which is the value that has to be right anyway.
         */
        config(['passkeys.redirect' => '/dashboard']);

        /*
         * Passkey sign-in never reaches `authenticateUsing`, so the account
         * gates are repeated here: an unverified account can still enrol one.
         *
         * The password lockout is deliberately not applied. A passkey cannot be
         * guessed, and without it anyone who knows an address could lock its
         * owner out of every way in.
         */
        Passkeys::authorizeLoginUsing(function (Request $request, PasskeyUser $user): bool {
            if (! $user instanceof User) {
                return false;
            }

            if (! $user->hasVerifiedEmail() || ! $user->status->canSignIn()) {
                event(new Failed('web', $user, ['email' => $user->email]));
            }

            if (! $user->hasVerifiedEmail()) {
                throw ValidationException::withMessages([
                    'credential' => __('Your email address is not verified. Check your inbox for the verification link, then sign in again.'),
                ]);
            }

            AccountAccess::assertCanSignIn($user);

            return true;
        });

        /*
         * Email one-time-code login. Sending is capped per email+IP so an
         * attacker cannot turn the endpoint into a mail bomb, and verification
         * is capped per IP so a six-digit code cannot be brute-forced. The
         * package keeps its own per-user attempt budget. The send response is
         * deliberately identical for known and unknown addresses — the
         * throttle is the abuse control, not enumeration.
         */
        RateLimiter::for('otp-send', function (Request $request) {
            $email = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute(3)->by($email.'|'.$request->ip()),
                // Per-IP ceiling: the email+IP key alone lets one host cycle
                // through addresses and turn the endpoint into a mail bomb.
                Limit::perMinute(10)->by('otp-send-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('otp-verify', static function (Request $request): array {
            // The address the code was sent to, held server-side since the send
            // step. Keyed by IP alone, one office behind NAT shares five tries.
            $email = (string) $request->session()->get('otp.email');

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(20)->by('otp-verify-ip:'.$request->ip()),
            ];
        });

        /*
         * The API token surface has its own bucket; sharing the web one would
         * let an API client exhaust a user's web login budget.
         */
        RateLimiter::for('api-login', function (Request $request) {
            $email = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by($email.'|'.$request->ip()),
                Limit::perMinute(20)->by('api-login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('api', function (Request $request) {
            $user = $request->user();

            return Limit::perMinute(60)->by(
                $user?->getAuthIdentifier() ?? $request->ip()
            );
        });
    }
}
