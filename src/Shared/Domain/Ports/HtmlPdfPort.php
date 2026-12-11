<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

/** Fills an HTML template's `${name}` variables and turns it into a PDF. */
interface HtmlPdfPort
{
    /** A value in this form is drawn as a picture, for signatures. */
    public const string IMAGE_VALUE = '#^data:image/(?:png|jpeg);base64,[A-Za-z0-9+/]+=*$#';

    /**
     * @param array<string, string> $variables by name, without `${}`; an `IMAGE_VALUE` is drawn when
     *                                         its bytes are a PNG or JPEG, and left blank otherwise
     * @return string the PDF bytes
     */
    public function render(string $html, array $variables = []): string;
}
