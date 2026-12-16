<?php

declare(strict_types=1);

use App\Jobs\SendSecurityAlert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

/**
 * Event discovery used to register every subscriber method a second time, which
 * doubled each audit row and security email.
 */
it('writes one audit row per sign-in', function (): void {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/dashboard');

    expect(Activity::query()->where('event', 'auth.login')->count())->toBe(1);
});

it('queues one security email per two-factor change', function (): void {
    Queue::fake();

    event(new TwoFactorAuthenticationDisabled(User::factory()->create()));

    Queue::assertPushed(SendSecurityAlert::class, 1);
});
