<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Enums;

/** The action half of a `{ACTION}_{SUBJECT}` permission name. */
enum TemplateAbility: string
{
    case ViewAny = 'VIEW_ANY';
    case View = 'VIEW';
    case Create = 'CREATE';
    case Update = 'UPDATE';
    case Delete = 'DELETE';
    case Restore = 'RESTORE';
    case BulkDelete = 'BULK_DELETE';
    case BulkRestore = 'BULK_RESTORE';
    case Export = 'EXPORT';
}
