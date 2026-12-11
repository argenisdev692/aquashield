<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Exports;

use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Modules\DocumentTemplates\Models\DocumentTemplateAlliance;
use Modules\DocumentTemplates\Models\TemplateModel;
use Modules\DocumentTemplates\Queries\TemplateBuilder;
use Shared\Support\SpreadsheetCell;

/** Row to column map of the template exports. Streaming and rendering stay behind `ExportPort`. */
final readonly class DocumentTemplateExportTransformer
{
    private const int CHUNK = 500;

    public function __construct(private TemplateKind $kind) {}

    /** @return list<string> */
    public function headers(): array
    {
        return [
            'Name',
            'Description',
            'Type',
            ...($this->kind === TemplateKind::Alliance ? ['Alliance company'] : []),
            ...($this->kind === TemplateKind::Adjuster ? ['Public adjuster'] : []),
            'File type',
            'Uploaded by',
            'Created at',
            'Updated at',
        ];
    }

    /**
     * Chunked, with the relations loaded once per chunk.
     *
     * @param TemplateBuilder<TemplateModel> $query
     * @return iterable<int, array<string, string|int|float>>
     */
    public function rows(TemplateBuilder $query): iterable
    {
        foreach ($query->lazy(self::CHUNK) as $template) {
            yield [
                'name' => SpreadsheetCell::sanitise($template->templateName()),
                'description' => SpreadsheetCell::sanitise($template->templateDescription()),
                'type' => SpreadsheetCell::sanitise($template->templateType()),
                ...($template instanceof DocumentTemplateAlliance
                    ? ['alliance_company' => SpreadsheetCell::sanitise($template->allianceCompany->alliance_company_name)]
                    : []),
                ...($template instanceof DocumentTemplateAdjuster
                    ? ['public_adjuster' => SpreadsheetCell::sanitise($template->publicAdjuster->name)]
                    : []),
                'file_type' => SpreadsheetCell::sanitise(strtoupper(pathinfo($template->path(), PATHINFO_EXTENSION))),
                'uploaded_by' => SpreadsheetCell::sanitise($template->uploader?->name),
                'created_at' => SpreadsheetCell::sanitise($template->created_at),
                'updated_at' => SpreadsheetCell::sanitise($template->updated_at),
            ];
        }
    }
}
