<?php

declare(strict_types=1);

namespace Modules\Portfolios\Enums;

use Shared\Application\DTOs\SelectOptionData;

/** Whether a portfolio is shown to the public (active) or kept as a draft (inactive). */
enum PortfolioStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    /** @return list<SelectOptionData> */
    public static function options(): array
    {
        return array_map(
            static fn (self $status): SelectOptionData => new SelectOptionData($status->value, ucfirst($status->value)),
            self::cases(),
        );
    }
}
