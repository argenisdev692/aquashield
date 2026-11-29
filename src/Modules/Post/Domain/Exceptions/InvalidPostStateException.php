<?php

declare(strict_types=1);

namespace Modules\Post\Domain\Exceptions;

use DomainException;
use Throwable;

final class InvalidPostStateException extends DomainException
{
    public static function scheduledDateRequired(): self
    {
        return new self('A scheduled post requires a future scheduled_at timestamp.');
    }

    public static function contentEmpty(): self
    {
        return new self('Post content must contain readable text.');
    }

    public static function generationNotOwned(): self
    {
        return new self('The AI generation does not belong to the current user.');
    }

    public static function generationNotCompleted(): self
    {
        return new self('The AI generation has not completed successfully.');
    }

    public static function withPrevious(string $message, Throwable $previous): self
    {
        return new self($message, 0, $previous);
    }
}
