<?php

declare(strict_types=1);

namespace Modules\Zones\Enums;

/** Which part of the property a zone belongs to. */
enum ZoneType: string
{
    case Interior = 'interior';
    case Exterior = 'exterior';
    case Roof = 'roof';
}
