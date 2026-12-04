<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Shared\Infrastructure\Http\ConnectionRetry;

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
