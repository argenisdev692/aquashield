<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Ai;

use Illuminate\Support\Facades\Log;
use Modules\Post\Domain\Ports\PostAiFailureLoggerPort;

final readonly class LogPostAiFailure implements PostAiFailureLoggerPort
{
    /** @param array<string, int|string> $safeContext */
    public function log(string $event, array $safeContext): void
    {
        Log::warning($event, $safeContext);
    }
}
