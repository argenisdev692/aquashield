<?php

declare(strict_types=1);

use App\Actions\Auth\ConsumeRecoveryCodeAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

function userWithConfirmedTwoFactor(): User
{
    $user = User::factory()->create();

    app(EnableTwoFactorAuthentication::class)($user);
    $user->forceFill(['two_factor_confirmed_at' => now()])->save();

    return $user->refresh();
}

it('counts a wrong API second factor toward the lockout', function (): void {
    $user = userWithConfirmedTwoFactor();

    foreach (range(1, 5) as $ignored) {
        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'password',
            'two_factor_code' => '000000',
        ])->assertUnprocessable();
    }

    expect($user->refresh()->locked_until?->isFuture())->toBeTrue();
});

it('locks and drops the pending challenge after wrong web second factors', function (): void {
    $user = userWithConfirmedTwoFactor();
    $this->withSession(['login.id' => $user->getKey()]);

    foreach (range(1, 5) as $ignored) {
        $this->post('/two-factor-challenge', ['code' => '000000']);
    }

    expect($user->refresh()->locked_until?->isFuture())->toBeTrue();
    $this->assertGuest();
    expect(session()->has('login.id'))->toBeFalse();
});

it('spends a recovery code only once', function (): void {
    $user = userWithConfirmedTwoFactor();
    $code = $user->recoveryCodes()[0];
    $consume = app(ConsumeRecoveryCodeAction::class);

    expect($consume->execute($user, $code))->toBeTrue()
        ->and($consume->execute($user, $code))->toBeFalse()
        ->and($consume->execute($user, 'not-a-code'))->toBeFalse();
});

it('signs in with Google when two-factor enrolment was never confirmed', function (): void {
    $user = User::factory()->create(['email' => 'ada@example.com']);
    app(EnableTwoFactorAuthentication::class)($user);

    Socialite::shouldReceive('driver->user')->andReturn(
        SocialiteUser::fake(['id' => 'google-9', 'email' => 'ada@example.com'])
            ->setRaw(['email_verified' => true]),
    );

    $this->get('/auth/google/callback')->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

it('never restores a session from a remember-me cookie', function (): void {
    $user = User::factory()->create();
    $user->forceFill(['remember_token' => 'issued-before'])->saveQuietly();

    expect(Auth::guard('web')->getProvider()->retrieveByToken($user->getKey(), 'issued-before'))->toBeNull();
});

it('audits a rejected email code', function (): void {
    $user = User::factory()->create();

    $this->withSession(['otp.email' => $user->email])
        ->postJson('/login/otp/verify', ['code' => '000000'])
        ->assertUnprocessable();

    expect(Activity::query()->where('event', 'auth.failed')->count())->toBe(1);
});

it('applies the account lifecycle to every Sanctum route', function (): void {
    $unguarded = collect(Route::getRoutes()->getRoutes())
        ->filter(static fn (RoutingRoute $route): bool => in_array('auth:sanctum', $route->gatherMiddleware(), true))
        ->reject(static fn (RoutingRoute $route): bool => in_array('account.active', $route->gatherMiddleware(), true))
        ->map(static fn (RoutingRoute $route): string => $route->uri())
        ->values()
        ->all();

    expect($unguarded)->toBe([]);
});

it('clears the browser history when it forces a sign-out', function (User $user, array $session): void {
    $this->actingAs($user)->withSession($session)->get('/dashboard')->assertRedirect('/login');

    expect($this->get('/login')->viewData('page')['clearHistory'] ?? false)->toBeTrue();
})->with([
    'idle session' => [
        fn (): User => User::factory()->create()->refresh(),
        fn (): array => ['auth.last_activity_at' => now()->subMinutes(7)->getTimestamp()],
    ],
    'suspended account' => [fn (): User => User::factory()->suspended()->create()->refresh(), []],
]);
