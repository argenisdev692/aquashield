<?php

declare(strict_types=1);

namespace Modules\Claims\Enums;

/** The generated documents of a claim that can be downloaded. */
enum ClaimDocumentKind
{
    case Agreement;
    case PublicAdjuster;
}
