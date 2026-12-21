<?php

declare(strict_types=1);

namespace Modules\Estimates\Enums;

/** The life of an estimate. An approved one is final: later work goes in a supplement. */
enum EstimateStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function canBecome(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Sent],
            self::Sent => [self::Draft, self::Approved, self::Rejected],
            self::Rejected => [self::Draft],
            self::Approved => [],
        }, true);
    }
}
