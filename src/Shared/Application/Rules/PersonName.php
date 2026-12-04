<?php

declare(strict_types=1);

namespace Shared\Application\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * A person name: Unicode letters, with a single space, apostrophe or hyphen
 * between them, 50 characters including spaces, and no letter three times in a
 * row. Accents are letters; digits and other punctuation are rejected. Callers
 * run `normalize` before validating, so the stored value and the validated value
 * agree.
 *
 * `resources/js/lib/names.ts` is the client mirror: keep both in step.
 */
final readonly class PersonName implements ValidationRule
{
    public const MAX_LENGTH = 50;

    /**
     * Collapses spaces, straightens curly apostrophes and capitalizes. A word
     * typed in a single case is Title Cased; mixed case such as "McDonald" is the
     * person's own.
     */
    public static function normalize(string $value): string
    {
        return implode(' ', array_map(
            static function (string $word): string {
                $singleCase = $word === mb_strtolower($word) || $word === mb_strtoupper($word);

                return self::capitalize($singleCase ? mb_strtolower($word) : $word);
            },
            explode(' ', Str::squish(str_replace(['‘', '’'], "'", $value))),
        ));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        if (mb_strlen($value) > self::MAX_LENGTH) {
            $fail('The :attribute may not be longer than 50 characters, spaces included.');

            return;
        }

        if (preg_match('/^\p{L}+(?:[ \'-]\p{L}+)*$/u', $value) !== 1) {
            $fail('The :attribute may contain letters, with a space, apostrophe or hyphen only between them.');

            return;
        }

        if (preg_match('/(\p{L})\1\1/iu', $value) === 1) {
            $fail('The :attribute may not repeat a letter more than twice in a row.');
        }
    }

    /**
     * Capitals open a word and each hyphenated part. After an apostrophe only a
     * one-letter prefix takes one: "O'Brien" and "D'Angelo", but "Ka'iulani".
     */
    private static function capitalize(string $word): string
    {
        $upper = static fn (array $match): string => $match[1].mb_strtoupper($match[2]);

        $word = (string) preg_replace_callback('/(^|-)(\p{Ll})/u', $upper, $word);

        return (string) preg_replace_callback('/((?:^|-)\p{L}\')(\p{Ll})/u', $upper, $word);
    }
}
