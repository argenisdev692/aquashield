<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Support;

use Illuminate\Support\Str;

/** The display name of an estimate, and the file name a download saves it under. */
final class EsxFileName
{
    public const int MAX_LENGTH = 200;

    /** Path separators and control characters, which no file name may carry. */
    public const string FORBIDDEN = '/[\/\\\\\x00-\x1F\x7F]/u';

    /** The name an upload gets when none is typed. */
    public static function fromUpload(string $clientName): string
    {
        $name = Str::squish((string) preg_replace(self::FORBIDDEN, ' ', Str::beforeLast($clientName, '.')));

        return Str::limit($name, self::MAX_LENGTH, '') ?: 'estimate';
    }

    public static function downloadName(string $fileName): string
    {
        $name = self::fromUpload(Str::endsWith(Str::lower($fileName), '.esx') ? $fileName : $fileName.'.esx');

        return $name.'.esx';
    }
}
