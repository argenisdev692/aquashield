<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Data;

use Spatie\LaravelData\Data;

/** What the navigation badge and the header menu poll. */
final class ContactSupportUnreadData extends Data
{
    /** @param list<ContactSupportPreviewData> $latest */
    public function __construct(
        public int $count,
        public array $latest,
    ) {}
}
