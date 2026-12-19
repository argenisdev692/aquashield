<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Pdf;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use Shared\Domain\Ports\HtmlPdfPort;

/**
 * Turns an HTML template into a PDF: fills its `${variables}` and, for a
 * fixed-layout "pdf2html" export, rewrites the page first. Such an export places
 * every word with a CSS transform and draws with inline SVG, and dompdf supports
 * neither well. Any other HTML is rendered as written.
 *
 * The template is treated as untrusted: dompdf gets no network, no PHP, no
 * script and no readable folder besides its own scratch space.
 */
final readonly class DompdfHtmlPdfAdapter implements HtmlPdfPort
{
    /** The first bytes of a PNG and of a JPEG. */
    private const array PICTURE_SIGNATURES = ["\x89PNG\r\n\x1a\n", "\xFF\xD8\xFF"];

    private const int DEFAULT_WIDTH = 816;

    private const int DEFAULT_HEIGHT = 1056;

    private const float POINTS_PER_PIXEL = 0.75;

    /** Far above any real face: what an embedded font may claim to unpack to. */
    private const int MAX_FONT_TABLES = 100;

    private const int MAX_FONT_BYTES = 16 * 1024 * 1024;

    /** dompdf puts the baseline this share of a face's line height down, at `line-height: 1`. */
    private const float BASELINE_SHARE = 0.88;

    /** Line height of the Helvetica that filled values are written in. */
    private const float VALUE_LINE_HEIGHT = 0.925;

    /**
     * @param array<string, string> $variables by name, without `${}`
     * @return string the PDF bytes
     */
    public function render(string $html, array $variables = []): string
    {
        [$width, $height] = $this->pageSize($html);
        // Embedded fonts are converted once and kept here, apart from the app's own.
        $fonts = storage_path('framework/cache/template-fonts');
        File::ensureDirectoryExists($fonts);

        return Pdf::setOption([
            'fontDir' => $fonts,
            'fontCache' => $fonts,
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
            'chroot' => storage_path('framework/cache'),
            'defaultFont' => 'Helvetica',
            'dpi' => 96,
        ])
            ->loadHTML($this->prepare($html, $variables))
            ->setPaper([0, 0, $width * self::POINTS_PER_PIXEL, $height * self::POINTS_PER_PIXEL])
            ->output();
    }

    /**
     * The HTML handed to dompdf. An unknown or empty variable becomes blank, so
     * no `${...}` is ever printed.
     *
     * @param array<string, string> $variables
     */
    public function prepare(string $html, array $variables = []): string
    {
        $fixed = $this->isFixedLayout($html);
        $filled = (string) preg_replace_callback(
            '/\$\{([a-z0-9_]+)\}/i',
            function (array $match) use ($variables, $fixed): string {
                $value = $this->value($variables[$match[1]] ?? '');

                // An embedded font only has the letters the template already uses.
                return $fixed && $value !== '' && ! str_starts_with($value, '<img')
                    ? '<span class="value">'.$value.'</span>'
                    : $value;
            },
            $html,
        );

        return $fixed ? $this->flatten($filled) : $filled;
    }

    private function value(string $value): string
    {
        if (preg_match(self::IMAGE_VALUE, $value) !== 1) {
            return htmlspecialchars($value, ENT_QUOTES);
        }

        // dompdf picks the format from the bytes, so an SVG named a PNG would be read as one.
        $head = (string) base64_decode(substr($value, (int) strpos($value, ',') + 1, 12));
        $isPicture = array_any(self::PICTURE_SIGNATURES, static fn (string $signature): bool => str_starts_with($head, $signature));

        // Lifted, so the signature rests on the line the variable stands on.
        return $isPicture ? '<img src="'.$value.'" style="position:relative;top:-16px;height:28px">' : '';
    }

    private function isFixedLayout(string $html): bool
    {
        return str_contains($html, 'class="page"') && str_contains($html, 'transform:matrix(');
    }

    /** @return array{int, int} page size in CSS pixels */
    private function pageSize(string $html): array
    {
        // Only a fixed-layout export states its page size. Any other HTML may carry
        // typed text that reads like one.
        return $this->isFixedLayout($html) && preg_match('/#p0\{width:(\d+)px;height:(\d+)px/', $html, $size) === 1
            ? [(int) $size[1], (int) $size[2]]
            : [self::DEFAULT_WIDTH, self::DEFAULT_HEIGHT];
    }

    /** Rebuilds a fixed-layout export with plain absolute positioning, in paint order. */
    private function flatten(string $html): string
    {
        [$width, $height] = $this->pageSize($html);
        $body = substr($html, (int) strpos($html, '<body'));
        $pages = preg_split('/(?=<div[^>]*class="page")/', $body) ?: [];
        array_shift($pages);
        $content = '';
        [$styles, $embedded] = $this->textStyles($html);

        foreach ($pages as $page) {
            $items = [...$this->images($page), ...$this->drawings($page), ...$this->texts($page, $embedded)];
            usort($items, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
            $content .= '<div class="page">'.implode('', array_column($items, 1))."</div>\n";
        }

        // One pixel short, or rounding pushes a blank page after each one.
        $pageHeight = $height - 1;

        return <<<HTML
            <!DOCTYPE html>
            <html lang="en"><head><meta charset="utf-8"><style>
            @page { margin: 0; }
            html, body { margin: 0; padding: 0; }
            .page { position: relative; width: {$width}px; height: {$pageHeight}px; overflow: hidden; page-break-after: always; }
            .page:last-child { page-break-after: auto; }
            .page img, .t { position: absolute; margin: 0; padding: 0; }
            .t { line-height: 1; white-space: pre; font-family: Helvetica; }
            .t img { position: static; }
            .value { font-family: Helvetica; }
            {$styles}
            </style></head><body>
            {$content}</body></html>
            HTML;
    }

    /**
     * The pooled text classes. A run set in an embedded web font keeps it, so
     * widths and ligatures match the source. dompdf caches fonts by family name,
     * so each one is named after its own bytes.
     *
     * @return array{string, array<string, float|null>} the CSS, and per embedded
     *                                                  class its baseline in ems
     */
    private function textStyles(string $html): array
    {
        preg_match_all(
            '/@font-face\{font-family:"(f\d+)";src:url\((data:font\/[a-z0-9]+;base64,[^)]+)\)([^}]*)\}/',
            $html,
            $faces,
            PREG_SET_ORDER,
        );
        $embedded = [];
        $styles = '';
        $baselines = [];

        foreach ($faces as [, $name, $source, $descriptors]) {
            [$source, $lineHeight] = $this->trueType($source);
            // A browser puts the baseline where the export says; dompdf has its own idea.
            $baseline = preg_match('/ascent-override:([\d.]+)%/', $descriptors, $ascent) === 1 ? (float) $ascent[1] / 100 : null;
            $shift = $baseline === null || $lineHeight === null ? 0.0 : round($baseline - self::BASELINE_SHARE * $lineHeight, 3);
            $embedded[$name] = ['family' => 'tpl'.md5($source), 'shift' => $shift, 'baseline' => $baseline];
            $styles .= "@font-face{font-family:'{$embedded[$name]['family']}';src:url({$source});font-weight:normal;font-style:normal}\n";
        }

        preg_match_all('/\.(c\d+)\{([^}]*)\}/', $html, $rules, PREG_SET_ORDER);

        foreach ($rules as [, $class, $declarations]) {
            preg_match('/font-family:([^;]*)/', $declarations, $family);
            $family = $family[1] ?? '';
            $rest = (string) preg_replace('/font-family:[^;]*;?/', '', $declarations);

            if (preg_match('/"(f\d+)"/', $family, $face) === 1 && isset($embedded[$face[1]])) {
                // The face already is bold or italic; asking again would miss it.
                $rest = (string) preg_replace('/font-(?:weight|style):[^;]*;?/', '', $rest);
                ['family' => $name, 'shift' => $shift, 'baseline' => $baselines[$class]] = $embedded[$face[1]];
                $styles .= ".{$class}{font-family:'{$name}';margin-top:{$shift}em;{$rest}}\n";

                continue;
            }

            $core = match (true) {
                str_contains($family, 'Times') => 'Times-Roman',
                str_contains($family, 'Courier') => 'Courier',
                default => 'Helvetica',
            };
            $styles .= ".{$class}{font-family:{$core};{$rest}}\n";
        }

        return [$styles, $baselines];
    }

    /**
     * dompdf draws only part of a WOFF face, so it is unpacked to the TrueType
     * file it wraps: a table directory plus zlib-compressed tables. The sizes
     * come from the file, so one that does not add up is handed back as it came.
     *
     * @return array{string, float|null} the font and its line height in ems
     */
    private function trueType(string $source): array
    {
        $woff = (string) base64_decode(substr($source, (int) strpos($source, ',') + 1));

        if (! str_starts_with($woff, 'wOFF') || strlen($woff) < 44) {
            return [$source, null];
        }

        ['flavor' => $flavor, 'count' => $count] = (array) unpack('Nflavor/Nlength/ncount', $woff, 4);

        if ($count < 1 || $count > self::MAX_FONT_TABLES || strlen($woff) < 44 + 20 * $count) {
            return [$source, null];
        }

        $total = 0;
        $power = (int) floor(log($count, 2));
        $directory = pack('Nnnnn', $flavor, $count, (2 ** $power) * 16, $power, ($count - 2 ** $power) * 16);
        $tables = '';
        $unitsPerEm = $height = 0;

        for ($i = 0; $i < $count; $i++) {
            ['tag' => $tag, 'offset' => $offset, 'packed' => $packed, 'size' => $size, 'checksum' => $checksum]
                = (array) unpack('a4tag/Noffset/Npacked/Nsize/Nchecksum', $woff, 44 + 20 * $i);
            $table = substr($woff, $offset, $packed);
            $total += $size;

            if ($total > self::MAX_FONT_BYTES || strlen($table) !== $packed) {
                return [$source, null];
            }

            $table = $packed < $size ? (string) @gzuncompress($table, $size) : $table;

            if (strlen($table) !== $size) {
                return [$source, null];
            }

            if ($tag === 'head' && $size >= 20) {
                ['units' => $unitsPerEm] = (array) unpack('nunits', $table, 18);
            } elseif ($tag === 'hhea' && $size >= 10) {
                // Read unsigned; the descender is a negative number.
                ['up' => $up, 'down' => $down, 'gap' => $gap] = (array) unpack('nup/ndown/ngap', $table, 4);
                $height = $up + (0x10000 - $down) % 0x10000 + $gap % 0x8000;
            }

            $directory .= pack('a4NNN', $tag, $checksum, 12 + 16 * $count + strlen($tables), $size);
            $tables .= str_pad($table, ($size + 3) & ~3, "\0");
        }

        return [
            'data:font/ttf;base64,'.base64_encode($directory.$tables),
            $unitsPerEm > 0 && $height > 0 ? $height / $unitsPerEm : null,
        ];
    }

    /**
     * @param array<string, float|null> $embedded
     * @return list<array{int, string}> paint order and markup
     */
    private function texts(string $page, array $embedded): array
    {
        preg_match_all(
            '/<div class="(c\d+) t" style="z-index:(\d+);transform:matrix\(([-\d.]+),([-\d.]+),[^,]+,[^,]+,([-\d.]+),([-\d.]+)\)[^"]*"([^>]*)>(.*?)<\/div>/s',
            $page,
            $runs,
            PREG_SET_ORDER,
        );

        return array_map(static function (array $run) use ($embedded): array {
            [, $class, $z, $a, $b, $x, $y, $attributes, $text] = $run;
            // The core fonts only cover Western European letters.
            $plain = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);
            $wide = mb_convert_encoding(mb_convert_encoding($plain, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252') !== $plain;
            $font = $wide && ! array_key_exists($class, $embedded) ? 'font-family:DejaVu Sans;' : '';
            // A run of filled values alone is set by Helvetica's own metrics.
            $rest = trim(strip_tags((string) preg_replace('#<span class="value">.*?</span>#s', '', $text)));

            if ($rest === '' && str_contains($text, 'class="value"') && isset($embedded[$class])) {
                $shift = round($embedded[$class] - self::BASELINE_SHARE * self::VALUE_LINE_HEIGHT, 3);
                $font = "font-family:Helvetica;margin-top:{$shift}em;";
            }
            // Side labels are written turned; the rest of the matrix is only position.
            $angle = (float) $b === 0.0 ? 0 : (int) round(rad2deg(atan2((float) $b, (float) $a)));
            $turn = $angle === 0 ? '' : "transform:rotate({$angle}deg);transform-origin:0 0;";
            // A run with `data-width` is a box: long values wrap inside it.
            $box = preg_match('/data-width="(\d+)"/', $attributes, $width) === 1
                ? "width:{$width[1]}px;white-space:pre-wrap;line-height:1.2;"
                : '';

            return [(int) $z, "<div class=\"{$class} t\" style=\"left:{$x}px;top:{$y}px;{$font}{$box}{$turn}\">{$text}</div>"];
        }, $runs);
    }

    /** @return list<array{int, string}> */
    private function images(string $page): array
    {
        preg_match_all('/<img class="(im|bg)" src="(data:image\/[a-z+]+;base64,[^"]+)"([^>]*)>/', $page, $images, PREG_SET_ORDER);
        $items = [];

        foreach ($images as [, $kind, $source, $attributes]) {
            if ($kind === 'bg') {
                preg_match('/width="([\d.]+)" height="([\d.]+)"/', $attributes, $size);
                [$z, $left, $top, $width, $height] = [0, 0.0, 0.0, (float) ($size[1] ?? 0), (float) ($size[2] ?? 0)];
            } else {
                $placed = preg_match(
                    '/z-index:(\d+);width:([\d.]+)px;height:([\d.]+)px;transform:matrix\(([-\d.]+),[-\d.]+,[-\d.]+,([-\d.]+),([-\d.]+),([-\d.]+)\)/',
                    $attributes,
                    $style,
                );

                if ($placed !== 1) {
                    continue;
                }

                [$z, $left, $top] = [(int) $style[1], (float) $style[6], (float) $style[7]];
                [$width, $height] = [(float) $style[2] * abs((float) $style[4]), (float) $style[3] * abs((float) $style[5])];
            }

            $items[] = [$z, "<img src=\"{$source}\" style=\"left:{$left}px;top:{$top}px;width:{$width}px;height:{$height}px\">"];
        }

        return $items;
    }

    /**
     * Each vector layer becomes a self-contained SVG picture.
     *
     * @return list<array{int, string}>
     */
    private function drawings(string $page): array
    {
        preg_match_all(
            '/<svg class="vec" style="z-index:(\d+);left:([-\d.]+)px;top:([-\d.]+)px[^"]*" width="([\d.]+)" height="([\d.]+)" viewBox="([^"]+)">(.*?)<\/svg>/s',
            $page,
            $layers,
            PREG_SET_ORDER,
        );

        return array_map(static function (array $layer): array {
            [, $z, $left, $top, $width, $height, $viewBox, $shapes] = $layer;
            // Clip paths live in another element and only trim page columns.
            $shapes = (string) preg_replace('/\sclip-path="[^"]*"/', '', $shapes);
            $svg = "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$width}\" height=\"{$height}\" viewBox=\"{$viewBox}\">{$shapes}</svg>";
            $source = 'data:image/svg+xml;base64,'.base64_encode($svg);

            return [(int) $z, "<img src=\"{$source}\" style=\"left:{$left}px;top:{$top}px;width:{$width}px;height:{$height}px\">"];
        }, $layers);
    }
}
