<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Data;

use Modules\DocumentTemplates\Models\TemplateModel;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The `template` prop of the show and edit screens, and the API detail body. */
#[MapOutputName(SnakeCaseMapper::class)]
final class DocumentTemplateDetailData extends Data
{
    public function __construct(public DocumentTemplateData $data) {}

    public static function fromModel(TemplateModel $template): self
    {
        return new self(DocumentTemplateData::fromModel($template));
    }
}
