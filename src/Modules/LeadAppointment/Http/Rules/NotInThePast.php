<?php

declare(strict_types=1);

namespace Modules\LeadAppointment\Http\Rules;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Modules\LeadAppointment\Domain\Enums\Region;

/**
 * A calendar date (`Y-m-d`) may not be before today in the office timezone.
 *
 * `after_or_equal:today` would read "today" in the application timezone, which
 * is not where the crew works. The date is compared as text, so no instant is
 * built and nothing can shift across the UTC boundary.
 *
 * `$unchanged` is the value the record already holds. Re-saving it is not a new
 * decision, so an old lead or a past closure stays editable; only a different
 * date is held to the rule.
 */
final readonly class NotInThePast implements ValidationRule
{
    public function __construct(
        private string $timezone,
        private ?string $unchanged = null,
    ) {}

    /**
     * Today in the zone of `$region`, or of the configured default region when
     * the region is missing or unknown.
     */
    public static function forRegion(?string $region, ?string $unchanged = null): self
    {
        $default = Region::from((string) config('lead-appointment.default_region', Region::Houston->value));

        return new self((Region::tryFrom((string) $region) ?? $default)->timezone(), $unchanged);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // A missing value is `nullable`'s call and a malformed one is
        // `date_format`'s; this rule only judges a well-formed date.
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return;
        }

        if ($value === $this->unchanged) {
            return;
        }

        if ($value < CarbonImmutable::now($this->timezone)->toDateString()) {
            $fail('Choose today or a later date.');
        }
    }
}
