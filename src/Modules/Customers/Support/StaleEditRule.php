<?php

declare(strict_types=1);

namespace Modules\Customers\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;

/**
 * "A save never lands on top of a change its author has not seen." The client
 * sends back the `updated_at` it read; this is the only place it is compared.
 *
 * The version is optional, so an API client that sends none keeps the last
 * write. The column holds whole seconds: two saves within one second share a
 * version. Compare while holding the row lock.
 */
final class StaleEditRule
{
    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return ['updated_at' => ['sometimes', 'nullable', 'string', 'date']];
    }

    /** @throws ValidationException */
    public static function assertUnchanged(?DateTimeInterface $current, ?string $seen): void
    {
        if ($current === null || $seen === null) {
            return;
        }

        if (CarbonImmutable::parse($seen)->getTimestamp() !== $current->getTimestamp()) {
            throw ValidationException::withMessages([
                'updated_at' => 'Someone else saved this record after you opened it. Reload the page to see their changes, then make yours again.',
            ]);
        }
    }
}
