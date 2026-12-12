<?php

declare(strict_types=1);

namespace Modules\Customers\Support;

use Spatie\Activitylog\Models\Activity;

/**
 * Personal data never reaches the audit table. The log still says which
 * fields of a record changed, so "who edited this customer's e-mail, and when"
 * stays answerable, but it never keeps the old or the new value.
 */
final class RedactedAudit
{
    public static function apply(Activity $activity): void
    {
        $changes = $activity->attribute_changes;

        $activity->attribute_changes = collect([
            'changed' => array_keys($changes['attributes'] ?? $changes['old'] ?? []),
        ]);
    }
}
