<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Exceptions;

use RuntimeException;

final class VideoGenerationException extends RuntimeException
{
    public static function provider(string $step, ?int $status = null): self
    {
        return new self(sprintf(
            'The video provider failed during [%s]%s.',
            $step,
            $status === null ? '' : " (HTTP {$status})",
        ));
    }

    public static function notConfigured(): self
    {
        return new self('The video provider is not configured.');
    }
}
