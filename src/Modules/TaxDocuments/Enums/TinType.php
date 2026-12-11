<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Enums;

enum TinType: string
{
    case Ssn = 'ssn';
    case Ein = 'ein';

    /** All but the last four digits hidden, in the shape the number is written. */
    public function mask(string $digits): string
    {
        $last = substr($digits, -4);

        return match ($this) {
            self::Ssn => "***-**-{$last}",
            self::Ein => "**-***{$last}",
        };
    }
}
