<?php

declare(strict_types=1);

use App\Actions\Fortify\UpdateUserPassword;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/** Recovery must also end access held through a linked Google identity. */
it('unlinks Google and lifts the lock on a password reset', function (): void {
    Queue::fake();

    $user = User::factory()->create(['google_id' => 'google-old']);
    $user->forceFill(['failed_login_attempts' => 3, 'locked_until' => now()->addHour()])->save();

    $this->post('/reset-password', [
        'token' => Password::broker()->createToken($user),
        'email' => $user->email,
        'password' => 'newpass1',
        'password_confirmation' => 'newpass1',
    ])->assertRedirect('/login');

    $user->refresh();

    expect($user->google_id)->toBeNull()
        ->and($user->locked_until)->toBeNull()
        ->and($user->failed_login_attempts)->toBe(0);
});

it('unlinks Google when the account owner changes the email', function (): void {
    Queue::fake();

    $user = User::factory()->create(['email' => 'old@gmail.com', 'google_id' => 'google-old']);

    $this->actingAs($user)->put('/user/profile-information', [
        'first_name' => 'Ada',
        'email' => 'new@gmail.com',
        'current_password' => 'password',
    ])->assertSessionHasNoErrors();

    expect($user->refresh()->email)->toBe('new@gmail.com')
        ->and($user->google_id)->toBeNull();
});

it('keeps the old password when the token revocation fails', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);

    DB::listen(static function (QueryExecuted $query): void {
        if (str_starts_with($query->sql, 'delete from "personal_access_tokens"')) {
            throw new RuntimeException('revocation failed');
        }
    });

    expect(fn () => app(UpdateUserPassword::class)->update($user, [
        'current_password' => 'password',
        'password' => 'newpass1',
        'password_confirmation' => 'newpass1',
    ]))->toThrow(RuntimeException::class);

    expect(Hash::check('password', (string) $user->fresh()?->password))->toBeTrue();
});
