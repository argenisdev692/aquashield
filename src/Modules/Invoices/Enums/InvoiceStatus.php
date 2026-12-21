<?php

declare(strict_types=1);

namespace Modules\Invoices\Enums;

/** The life of an invoice. A paid or cancelled one is final. */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    /** The only statuses an invoice may be deleted in, and then only with no payment on it. */
    public const array DELETABLE = [self::Draft, self::Cancelled];

    public function canBecome(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Draft => [self::Sent, self::Cancelled],
            self::Sent => [self::Draft, self::Paid, self::Cancelled],
            self::Paid, self::Cancelled => [],
        }, true);
    }
}
