<?php

declare(strict_types=1);

namespace Shared\Domain\Enums;

/** How serious a type of damage or a cause of loss is. */
enum Severity: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
}
