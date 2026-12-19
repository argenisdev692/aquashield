<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The photos of the property itself, taken before the affected areas. */
#[TypeScript]
enum PresentationPhotoType: string
{
    case FrontHouse = 'front_house';
    case HouseNumber = 'house_number';

    public function max(): int
    {
        return match ($this) {
            self::FrontHouse => 3,
            self::HouseNumber => 1,
        };
    }
}
