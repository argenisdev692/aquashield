<?php

declare(strict_types=1);

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/** A public auth endpoint must answer alike whether or not the account exists. */
it('answers a reset-link request identically for known and unknown addresses', function (): void {
    Notification::fake();
    $user = User::factory()->create();

    $known = $this->postJson('/forgot-password', ['email' => $user->email])->assertOk();
    $unknown = $this->postJson('/forgot-password', ['email' => 'nobody@gmail.com'])->assertOk();

    expect($unknown->json())->toBe($known->json());
    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

it('queues the reset email so the response time does not depend on sending it', function (): void {
    expect(new ResetPasswordNotification('token'))->toBeInstanceOf(ShouldQueue::class);
});

it('refuses a bad reset identically for known and unknown addresses', function (): void {
    $user = User::factory()->create();
    $payload = ['token' => 'wrong', 'password' => 'newpass1', 'password_confirmation' => 'newpass1'];

    $known = $this->postJson('/reset-password', [...$payload, 'email' => $user->email])->assertUnprocessable();
    $unknown = $this->postJson('/reset-password', [...$payload, 'email' => 'nobody@gmail.com'])->assertUnprocessable();

    expect($unknown->json())->toBe($known->json());
});

it('refuses an email code identically for unknown, active and suspended accounts', function (): void {
    $emails = [
        'nobody@gmail.com',
        User::factory()->create()->email,
        User::factory()->suspended()->create()->email,
    ];

    $answers = array_map(
        fn (string $email): mixed => $this->withSession(['otp.email' => $email])
            ->postJson('/login/otp/verify', ['code' => '000000'])
            ->assertUnprocessable()
            ->json(),
        $emails,
    );

    expect(array_unique($answers, SORT_REGULAR))->toHaveCount(1);
});

it('answers a locked account like an unknown one on both password transports', function (string $uri): void {
    $locked = User::factory()->create(['locked_until' => now()->addHour()]);
    $payload = ['password' => 'password', 'device_name' => 'pest'];

    $known = $this->postJson($uri, [...$payload, 'email' => $locked->email])->assertUnprocessable();
    $unknown = $this->postJson($uri, [...$payload, 'email' => 'nobody@gmail.com'])->assertUnprocessable();

    expect($known->json())->toBe($unknown->json());
    $this->assertGuest();
})->with(['/login', '/api/auth/login']);
