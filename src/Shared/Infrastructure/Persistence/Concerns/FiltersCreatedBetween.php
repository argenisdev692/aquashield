<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Persistence\Concerns;

use Illuminate\Support\Carbon;

/** The one `created_at` day window of the list builders that filter by time zone. */
trait FiltersCreatedBetween
{
    /**
     * `>= from 00:00` and `< to + 1 day`, so `created_at` stays indexable and `to` is inclusive.
     * The days are those of `$timezone`; the bounds are converted to UTC, as the column is stored.
     * The day is added before converting, so a daylight-saving change keeps its real length.
     */
    public function createdBetween(?string $from, ?string $to, ?string $timezone = null): static
    {
        $timezone ??= 'UTC';

        if ($from !== null) {
            $this->where($this->qualifyColumn('created_at'), '>=', Carbon::parse($from, $timezone)->startOfDay()->utc());
        }

        if ($to !== null) {
            $this->where($this->qualifyColumn('created_at'), '<', Carbon::parse($to, $timezone)->startOfDay()->addDay()->utc());
        }

        return $this;
    }
}
