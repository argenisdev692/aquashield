<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Shared\Infrastructure\Http\ConnectionRetry;

it('logs a browser error with personal data masked', function (): void {
    Log::spy();

    $this->postJson('/client-errors', [
        'kind' => 'render',
        'message' => "Failed for jane@example.com\nphone +1 305 555 0100",
        'path' => '/leads?search=jane',
    ])->assertNoContent();

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $message === 'client.error'
            && $context['message'] === 'Failed for [email] phone [number]'
            && $context['path'] === '/leads',
    );
});

it('rejects an unknown kind and an oversized message', function (): void {
    $this->postJson('/client-errors', ['kind' => 'other', 'message' => str_repeat('a', 501)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['kind', 'message']);
});

it('does not retry a response that raised no exception', function (): void {
    expect(ConnectionRetry::neverSent(null))->toBeFalse();
});

it('retries only a request that never left', function (string $message, bool $expected): void {
    expect(ConnectionRetry::neverSent(new ConnectionException($message)))->toBe($expected);
})->with([
    'dns' => ['cURL error 6: Could not resolve host', true],
    'refused' => ['cURL error 7: Failed to connect', true],
    'timeout' => ['cURL error 28: Operation timed out', false],
]);
