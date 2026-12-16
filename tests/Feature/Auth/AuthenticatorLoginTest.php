<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * An authenticator code alone was a single, guessable factor. Passkeys and the
 * emailed code are the passwordless routes; TOTP is only ever a second factor.
 */
it('no longer signs anyone in with an email and an authenticator code', function (): void {
    $user = User::factory()->create();

    $this->post('/login/authenticator', ['email' => $user->email, 'code' => '123456'])
        ->assertNotFound();

    $this->assertGuest();
});
