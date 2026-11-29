<?php

declare(strict_types=1);

namespace Modules\Post\Domain\Ports;

interface PostAiFailureLoggerPort
{
    /**
     * @param array<string, int|string> $safeContext
     */
    public function log(string $event, array $safeContext): void;
}
