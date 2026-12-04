<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

$report = fn (array $overrides = []): array => [
    'kind' => 'render',
    'name' => 'TypeError',
    'path' => '/settings/profile',
    'info' => 'render function',
    'source' => 'app-Ab12.js:1:2048',
    ...$overrides,
];

it('rejects a guest', function () use ($report) {
    $this->postJson('/client-errors', $report())->assertUnauthorized();
});

it('logs the failure with the route pattern and nothing else', function () use ($report) {
    Log::spy();
    $uuid = (string) Str::uuid();

    $this->actingAs(User::factory()->create())
        ->postJson('/client-errors', $report([
            'path' => "/users/{$uuid}",
            'message' => 'jane@example.com is invalid',
        ]))
        ->assertNoContent();

    Log::shouldHaveReceived('warning')->once()->with('client.error', [
        'kind' => 'render',
        'name' => 'TypeError',
        'route' => 'users/{user}',
        'info' => 'render function',
        'source' => 'app-Ab12.js:1:2048',
    ]);
});

it('accepts the label of a query that stayed failed', function () use ($report) {
    $this->actingAs(User::factory()->create())
        ->postJson('/client-errors', $report([
            'kind' => 'query',
            'name' => 'HttpRequestError',
            'info' => 'query social-media/generation status 503',
        ]))
        ->assertNoContent();
});

it('accepts a visit that never reached the server', function () use ($report) {
    $this->actingAs(User::factory()->create())
        ->postJson('/client-errors', $report([
            'kind' => 'network',
            'name' => 'HttpNetworkError',
            'info' => 'visit post',
            'source' => null,
        ]))
        ->assertNoContent();
});

it('does not echo a path that matches no route', function () use ($report) {
    Log::spy();

    $this->actingAs(User::factory()->create())
        ->postJson('/client-errors', $report(['path' => '/not-a-page/secret-token']))
        ->assertNoContent();

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $context['route'] === 'unmatched',
    );
});

it('refuses free text', function (string $field, string $value) use ($report) {
    $this->actingAs(User::factory()->create())
        ->postJson('/client-errors', $report([$field => $value]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown kind' => ['kind', 'whatever'],
    'a message as the name' => ['name', 'Cannot read jane@example.com'],
    'a query string' => ['path', '/leads?email=jane@example.com'],
    'free text as info' => ['info', 'jane@example.com'],
    'a url as the source' => ['source', 'https://example.com/app.js?token=1:1:1'],
]);

it('does not keep an idle session alive', function () use ($report) {
    $lastActivity = now()->subMinute()->getTimestamp();

    $this->actingAs(User::factory()->create())
        ->withSession(['auth.last_activity_at' => $lastActivity])
        ->postJson('/client-errors', $report())
        ->assertNoContent()
        ->assertSessionHas('auth.last_activity_at', $lastActivity);
});

it('is throttled', function () use ($report) {
    $this->actingAs(User::factory()->create());

    foreach (range(1, 10) as $attempt) {
        $this->postJson('/client-errors', $report())->assertNoContent();
    }

    $this->postJson('/client-errors', $report())->assertTooManyRequests();
});
