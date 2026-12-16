<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

it('keeps the original sign-in time across a refresh and kills the old token', function (): void {
    $user = User::factory()->create();
    $issued = $user->createToken('api', ['*'], now()->addHour());
    $issued->accessToken->forceFill(['created_at' => now()->subDays(2)])->save();

    $next = $this->withToken($issued->plainTextToken)->postJson('/api/auth/refresh')->assertOk()->json('token');

    expect(PersonalAccessToken::findToken($issued->plainTextToken))->toBeNull()
        ->and(PersonalAccessToken::findToken($next)?->created_at?->isSameDay(now()->subDays(2)))->toBeTrue();
});

it('refuses to refresh a session past its absolute limit', function (): void {
    $user = User::factory()->create();
    $issued = $user->createToken('api', ['*'], now()->addHour());
    $issued->accessToken->forceFill(['created_at' => now()->subDays(8)])->save();

    $this->withToken($issued->plainTextToken)->postJson('/api/auth/refresh')->assertUnauthorized();

    expect($user->tokens()->count())->toBe(0);
});

it('never lets a refreshed token outlive the session limit', function (): void {
    $this->freezeSecond();

    $user = User::factory()->create();
    $issued = $user->createToken('api', ['*'], now()->addHour());
    $issued->accessToken->forceFill(['created_at' => now()->subDays(7)->addHour()])->save();

    $next = $this->withToken($issued->plainTextToken)->postJson('/api/auth/refresh')->assertOk()->json('token');

    expect(PersonalAccessToken::findToken($next)?->expires_at?->equalTo(now()->addHour()))->toBeTrue();
});
