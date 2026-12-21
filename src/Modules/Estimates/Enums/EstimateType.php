<?php

declare(strict_types=1);

namespace Modules\Estimates\Enums;

/** Emergency work and repair work are estimated and billed apart. */
enum EstimateType: string
{
    case Mitigation = 'mitigation';
    case Reconstruction = 'reconstruction';
}
