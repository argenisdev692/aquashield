<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Support;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Shared\Domain\Ports\HtmlPdfPort;

/**
 * Bounds what one render costs. Text is laid out word by word and a picture is
 * unpacked pixel by pixel, so each has its own limit: in file size alone a flat
 * picture of any dimensions looks small.
 */
final readonly class TemplateVariableValues implements ValidationRule
{
    private const int MAX_TEXT = 2_000;

    /** All pictures together: about 2.5 s and 150 MB. A signature needs a fraction. */
    private const int MAX_PIXELS = 4_000_000;

    private const array FORMATS = [IMAGETYPE_PNG, IMAGETYPE_JPEG];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pixels = 0;

        // What is not a string is refused by the rule on each value.
        foreach (array_filter(is_array($value) ? $value : [], is_string(...)) as $filled) {
            if (preg_match(HtmlPdfPort::IMAGE_VALUE, $filled) !== 1) {
                if (mb_strlen($filled) > self::MAX_TEXT) {
                    $fail('A value may not be longer than '.self::MAX_TEXT.' characters.');

                    return;
                }

                continue;
            }

            // Only the header is read for the dimensions; nothing is unpacked.
            $size = @getimagesizefromstring((string) base64_decode(substr($filled, (int) strpos($filled, ',') + 1), true));

            if ($size === false || ! in_array($size[2], self::FORMATS, true)) {
                $fail('A picture must be a real PNG or JPEG.');

                return;
            }

            $pixels += $size[0] * $size[1];
        }

        if ($pixels > self::MAX_PIXELS) {
            $fail('The pictures are too large: at most '.(self::MAX_PIXELS / 1_000_000).' megapixels together.');
        }
    }
}
