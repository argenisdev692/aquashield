<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Enums;

enum PayeeKind: string
{
    case Company = 'company';
    case Individual = 'individual';
    case Vendor = 'vendor';
}
