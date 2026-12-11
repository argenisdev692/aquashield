<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Enums;

enum W9Status: string
{
    case Draft = 'draft';
    case Signed = 'signed';
    case Superseded = 'superseded';
    case Rejected = 'rejected';

    /** Where a form may go from here. Nothing returns to draft. */
    public function canBecome(self $next): bool
    {
        return match ($this) {
            self::Draft => $next === self::Signed || $next === self::Rejected,
            self::Signed => $next === self::Superseded,
            self::Superseded, self::Rejected => false,
        };
    }
}
