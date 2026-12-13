<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Enums;

/** Line 3a: the tax classification a limited liability company reports as. */
enum LlcClassification: string
{
    case CCorporation = 'C';
    case SCorporation = 'S';
    case Partnership = 'P';
}
