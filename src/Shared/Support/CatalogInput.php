<?php

declare(strict_types=1);

namespace Shared\Support;

use Illuminate\Support\Str;
use Shared\Domain\Services\UsPhoneNormalizer;

/** Canonical forms and rules for the fields reference catalogues have in common. */
final class CatalogInput
{
    /**
     * Applied before validation, so the uniqueness rule compares what would
     * actually be written.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input, string $nameKey): array
    {
        if (is_string($input[$nameKey] ?? null)) {
            $input[$nameKey] = Str::squish($input[$nameKey]);
        }

        if (is_string($input['phone'] ?? null)) {
            $input['phone'] = UsPhoneNormalizer::normalize($input['phone']);
        }

        if (is_string($input['email'] ?? null)) {
            $input['email'] = mb_strtolower($input['email']);
        }

        return $input;
    }

    /** @return list<string> */
    public static function phoneRules(): array
    {
        return ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^(?=(?:\D*\d){7})\+?[0-9\s().-]{7,20}$/'];
    }

    /** @return list<string> */
    public static function emailRules(): array
    {
        return ['sometimes', 'nullable', 'string', 'email:rfc', 'max:255'];
    }

    /**
     * The scheme allowlist keeps `javascript:` out of a rendered link.
     *
     * @return list<string>
     */
    public static function urlRules(int $max = 255): array
    {
        return ['sometimes', 'nullable', 'string', 'url:http,https', 'max:'.$max];
    }
}
