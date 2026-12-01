<?php

declare(strict_types=1);

namespace Modules\Campaigns\Domain\Exceptions;

use RuntimeException;

final class InvalidStoryboardException extends RuntimeException
{
    public static function reason(string $reason): self
    {
        return new self('Invalid storyboard: '.$reason);
    }
}
