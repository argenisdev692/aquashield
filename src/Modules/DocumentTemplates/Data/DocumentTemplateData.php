<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Data;

use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Modules\DocumentTemplates\Models\DocumentTemplateAlliance;
use Modules\DocumentTemplates\Models\TemplateModel;
use Shared\Application\DTOs\SelectOptionData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One template of any kind. The object key and numeric ids are never part of it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class DocumentTemplateData extends Data
{
    public function __construct(
        public string $uuid,
        public string $templateName,
        public ?string $templateDescription,
        public string $templateType,
        public string $fileName,
        public string $fileExtension,
        public ?string $uploadedByName,
        public ?SelectOptionData $allianceCompany,
        public ?SelectOptionData $publicAdjuster,
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    /** Needs the list relations loaded: see `TemplateBuilder::withListRelations()`. */
    public static function fromModel(TemplateModel $template): self
    {
        $path = $template->path();

        return new self(
            uuid: $template->uuid,
            templateName: $template->templateName(),
            templateDescription: $template->templateDescription(),
            templateType: $template->templateType(),
            fileName: basename($path),
            fileExtension: pathinfo($path, PATHINFO_EXTENSION),
            uploadedByName: $template->uploader?->name,
            allianceCompany: $template instanceof DocumentTemplateAlliance
                ? new SelectOptionData($template->allianceCompany->uuid, $template->allianceCompany->alliance_company_name)
                : null,
            publicAdjuster: $template instanceof DocumentTemplateAdjuster
                ? new SelectOptionData($template->publicAdjuster->uuid, $template->publicAdjuster->name)
                : null,
            createdAt: $template->created_at?->toIso8601String(),
            updatedAt: $template->updated_at?->toIso8601String(),
            deletedAt: $template->deleted_at?->toIso8601String(),
        );
    }
}
