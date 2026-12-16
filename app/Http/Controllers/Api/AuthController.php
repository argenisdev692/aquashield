<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Actions\Auth\ClearLoginFailuresAction;
use App\Actions\Auth\ConsumeRecoveryCodeAction;
use App\Actions\Auth\IssueApiTokenAction;
use App\Actions\Auth\RecordFailedLoginAction;
use App\Actions\Auth\RotateApiTokenAction;
use App\Data\Auth\AuthTokenData;
use App\Data\Auth\UserData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Auth\LoginRequest;
use App\Models\User;
use App\Support\AccountAccess;
use App\Support\AccountLockout;
use App\Support\AuthRequestContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Laravel\Sanctum\NewAccessToken;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\StoragePort;
use Throwable;

/**
 * Sanctum token surface for mobile/external clients.
 *
 * The web stays on Fortify sessions; this controller is deliberately a second
 * transport over the same user, password and TOTP rules. It never puts a raw
 * Eloquent model on the wire (Spatie Data allowlist) and never logs a password
 * or a token.
 */
final class AuthController extends Controller
{
    public function __construct(
        private readonly TwoFactorAuthenticationProvider $twoFactor,
        private readonly AuditPort $audit,
        private readonly StoragePort $storage,
        private readonly RecordFailedLoginAction $recordFailedLogin,
        private readonly ClearLoginFailuresAction $clearLoginFailures,
        private readonly IssueApiTokenAction $issueToken,
        private readonly RotateApiTokenAction $rotateToken,
        private readonly ConsumeRecoveryCodeAction $consumeRecoveryCode,
    ) {}

    public function login(LoginRequest $request): AuthTokenData
    {
        $email = Str::lower($request->string('email')->toString());
        $user = User::query()->where('email', $email)->first();

        $matches = $this->passwordMatches($user, $request->string('password')->toString());

        /*
         * Same durable lock as the web transport, over the same user row, and
         * the same answer as a wrong password so it does not confirm the account.
         */
        $locked = $user instanceof User && AccountLockout::active($user);

        if (! $user instanceof User || ! $matches || $locked) {
            if ($user instanceof User && ! $locked) {
                $this->recordFailedLogin->execute($user);
            }

            $this->auditFailure($email);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        if (! $user->hasVerifiedEmail()) {
            $this->auditFailure($email);

            throw ValidationException::withMessages([
                'email' => __('Your email address is not verified. Check your inbox for the verification link, then sign in again.'),
            ]);
        }

        AccountAccess::assertCanSignIn($user);

        $this->assertTwoFactor($user, $request);

        // The password and the second factor both checked out: restart the
        // five-attempt budget. Web logins do this in AuthEventSubscriber.
        $this->clearLoginFailures->execute($user);

        $device = trim($request->string('device_name')->toString()) ?: 'api';
        $newToken = $this->issueToken->execute($user, $device);

        $this->audit('auth.api.login', $user, [
            'device_name' => $device,
            'expires_at' => $newToken->accessToken->expires_at?->toIso8601String(),
        ]);

        return $this->tokenData($user, $newToken);
    }

    public function refresh(Request $request): AuthTokenData
    {
        if ($request->bearerToken() === null) {
            abort(401);
        }

        $user = $this->authenticatedUser($request);
        $newToken = $this->rotateToken->execute($user, $user->currentAccessToken());

        $this->audit('auth.api.refresh', $user, [
            'expires_at' => $newToken->accessToken->expires_at?->toIso8601String(),
        ]);

        return $this->tokenData($user, $newToken);
    }

    public function me(Request $request): UserData
    {
        return UserData::fromModel($this->authenticatedUser($request), $this->storage);
    }

    public function logout(Request $request): Response
    {
        if ($request->bearerToken() === null) {
            abort(401);
        }

        $user = $this->authenticatedUser($request);
        $current = $user->currentAccessToken();
        $current->delete();

        $this->audit('auth.api.logout', $user);

        return response()->noContent();
    }

    /**
     * An unknown address costs one hash too, so response time does not say
     * whether the account exists.
     */
    private function passwordMatches(?User $user, string $password): bool
    {
        if (! $user instanceof User) {
            Hash::make($password);

            return false;
        }

        return Hash::check($password, (string) $user->password);
    }

    private function assertTwoFactor(User $user, LoginRequest $request): void
    {
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            return;
        }

        $recoveryCode = trim($request->string('recovery_code')->toString());

        if ($recoveryCode !== '') {
            if ($this->consumeRecoveryCode->execute($user, $recoveryCode)) {
                return;
            }

            $this->rejectSecondFactor($user);

            throw ValidationException::withMessages([
                'recovery_code' => __('The provided two factor recovery code was invalid.'),
            ]);
        }

        $code = trim($request->string('two_factor_code')->toString());

        if ($code === '') {
            throw ValidationException::withMessages([
                'two_factor_code' => __('Two-factor authentication is required for this account.'),
            ]);
        }

        $secret = Fortify::currentEncrypter()->decrypt((string) $user->two_factor_secret);

        if (! $this->twoFactor->verify($secret, $code)) {
            $this->rejectSecondFactor($user);

            throw ValidationException::withMessages([
                'two_factor_code' => __('The provided two factor authentication code was invalid.'),
            ]);
        }
    }

    /** A wrong second factor spends the same budget as a wrong password. */
    private function rejectSecondFactor(User $user): void
    {
        $this->recordFailedLogin->execute($user);
        $this->auditFailure((string) $user->email);
    }

    private function tokenData(User $user, NewAccessToken $token): AuthTokenData
    {
        return new AuthTokenData(
            token: $token->plainTextToken,
            tokenType: 'Bearer',
            expiresAt: (string) $token->accessToken->expires_at?->toIso8601String(),
            user: UserData::fromModel($user, $this->storage),
        );
    }

    private function auditFailure(string $email): void
    {
        try {
            $this->audit->log('auth.api.failed', null, [
                'email' => $email,
                ...AuthRequestContext::properties(),
            ], null, 'auth');
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param array<string, scalar|null> $properties
     */
    private function audit(string $event, User $user, array $properties = []): void
    {
        try {
            $this->audit->log($event, $user, [
                ...$properties,
                ...AuthRequestContext::properties(),
            ], $user, 'auth');
        } catch (Throwable $exception) {
            // Audit failure must not turn a successful login into a 500.
            report($exception);
        }
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        return $user;
    }
}
