<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Domain\Exceptions;

use RuntimeException;

/**
 * A date the operator set points at a day that is over. It names the field so
 * the form can show the sentence under the control that owns it. The sentences
 * are constants because a FormRequest rule says the same thing about a new value.
 */
final class PastDateException extends RuntimeException
{
    public const string TODAY_OR_LATER = 'Choose today or a later date.';

    public const string INSPECTION = 'A pending or confirmed inspection cannot be in the past. Pick a later day, or mark it completed or declined.';

    private function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }

    public static function followUp(): self
    {
        return new self('follow_up_date', self::TODAY_OR_LATER);
    }

    public static function inspection(): self
    {
        return new self('inspection_date', self::INSPECTION);
    }

    public static function closure(): self
    {
        return new self('date', self::TODAY_OR_LATER);
    }
}
