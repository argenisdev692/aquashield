<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Support;

/**
 * Part II of Form W-9 (Rev. March 2024), word for word: what a signer accepts
 * under penalties of perjury. A test holds it to the text of the printed form.
 */
final class W9CertificationWording
{
    public const string REVISION = '2024-03';

    public const array STATEMENTS = [
        'Under penalties of perjury, I certify that:',
        '1. The number shown on this form is my correct taxpayer identification number (or I am waiting for a number to be issued to me); and',
        '2. I am not subject to backup withholding because (a) I am exempt from backup withholding, or (b) I have not been notified by the Internal Revenue Service (IRS) that I am subject to backup withholding as a result of a failure to report all interest or dividends, or (c) the IRS has notified me that I am no longer subject to backup withholding; and',
        '3. I am a U.S. citizen or other U.S. person (defined below); and',
        '4. The FATCA code(s) entered on this form (if any) indicating that I am exempt from FATCA reporting is correct.',
    ];

    public static function text(): string
    {
        return implode("\n", self::STATEMENTS);
    }

    public static function sha256(): string
    {
        return hash('sha256', self::text());
    }
}
