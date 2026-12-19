<?php

declare(strict_types=1);

namespace Modules\ScopeSheets\Support;

use Carbon\CarbonImmutable;
use Modules\ScopeSheets\Models\ScopeSheet;
use Modules\ScopeSheets\Models\ScopeSheetPhoto;
use Modules\ScopeSheets\Models\ScopeSheetZone;
use Shared\Domain\Ports\ClaimDirectory;
use Shared\Domain\Ports\HtmlPdfPort;

/**
 * The printed scope sheet, in the order of the 2024 document: the facts and the
 * front of the house, the property photos, each area with its notes, and the
 * signatures.
 */
final readonly class ScopeSheetPdf
{
    private const int PHOTOS_PER_PAGE = 4;

    public function __construct(
        private ClaimDirectory $claims,
        private ScopeSheetPhotoStorage $photos,
        private HtmlPdfPort $renderer,
    ) {}

    /**
     * @param ScopeSheet $sheet with `loadContents()`
     * @return string the PDF bytes
     */
    public function render(ScopeSheet $sheet): string
    {
        $print = fn (ScopeSheetPhoto $photo): array => $this->photos->printable($photo->photo_path);
        $presentation = array_values($sheet->presentationPhotos->map($print)->all());
        $areas = array_values($sheet->zones->map(fn (ScopeSheetZone $area): array => [
            'title' => $area->zone_order.'. '.$area->zone->zone_name,
            'notes' => (string) $area->zone_notes,
            'pages' => array_chunk(array_values($area->photos->map($print)->all()), self::PHOTOS_PER_PAGE),
        ])->all());

        $html = view('documents.scope-sheet', [
            'claim' => $this->claims->documentValues($sheet->claim_id),
            'description' => (string) $sheet->scope_sheet_description,
            'inspector' => trim($sheet->author->first_name.' '.$sheet->author->last_name),
            'affectedAreas' => $sheet->zones->map(static fn (ScopeSheetZone $area): string => (string) $area->zone->zone_name)
                ->unique()->implode(', '),
            // The first front-of-house photo is first in the album.
            'cover' => $sheet->presentationPhotos->first()?->photo_type?->value === 'front_house' ? $presentation[0] : null,
            'presentationPages' => array_chunk($presentation, self::PHOTOS_PER_PAGE),
            'areas' => $areas,
            'date' => CarbonImmutable::now((string) config('claims.timezone'))->format('m/d/Y'),
        ])->render();

        // The renderer fills `${name}` placeholders; typed text must stay as written.
        return $this->renderer->render(str_replace('${', '&#36;{', $html));
    }
}
