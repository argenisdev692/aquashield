<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Application\Support;

/**
 * Social copy is plain text, never HTML. AI output and manual edits pass
 * through this boundary so a generated `<script>`-shaped string cannot become
 * stored XSS in a future renderer or an API consumer.
 */
final readonly class SocialMediaTextSanitizer
{
    public function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = strip_tags($value);
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $clean) ?? $clean;

        return trim($clean);
    }

    /**
     * @param list<string> $hashtags
     * @return list<string>
     */
    public function hashtags(array $hashtags): array
    {
        $clean = [];

        foreach ($hashtags as $tag) {
            $value = $this->clean((string) $tag);

            if ($value !== null && $value !== '') {
                $clean[] = $value;
            }
        }

        return array_values(array_unique($clean));
    }
}
