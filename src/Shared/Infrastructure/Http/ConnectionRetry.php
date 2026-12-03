<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Http;

use Illuminate\Http\Client\ConnectionException;
use Throwable;

/**
 * `Http::retry()` predicate for failures where the request never left: DNS (6),
 * refused/unreachable (7) and TLS handshake (35). Repeating those cannot charge
 * or write twice. Timeouts (28) are excluded because the provider may have done
 * the work, and a second wait would eat the caller's job timeout.
 */
final class ConnectionRetry
{
    /** Total attempts: the first call plus one retry. */
    public const int ATTEMPTS = 2;

    public static function neverSent(?Throwable $exception): bool
    {
        return $exception instanceof ConnectionException
            && preg_match('/cURL error (6|7|35):/', $exception->getMessage()) === 1;
    }
}
