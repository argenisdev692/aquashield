<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Enums;

/** Line 3a of Form W-9: exactly one box. */
enum TaxClassification: string
{
    case Individual = 'individual';
    case CCorporation = 'c_corporation';
    case SCorporation = 's_corporation';
    case Partnership = 'partnership';
    case TrustEstate = 'trust_estate';
    case Llc = 'llc';
    case Other = 'other';
}
