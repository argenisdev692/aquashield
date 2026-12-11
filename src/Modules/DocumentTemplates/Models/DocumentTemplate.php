<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Models;

use Database\Factories\DocumentTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Modules\DocumentTemplates\Queries\TemplateBuilder;

/**
 * A company-wide document template.
 *
 * @property string $template_name
 * @property string|null $template_description
 * @property string $template_type
 * @property string $template_path
 *
 * @mixin \Eloquent
 */
#[Table('document_templates')]
#[Fillable(['template_name', 'template_description', 'template_type'])]
#[UseEloquentBuilder(TemplateBuilder::class)]
final class DocumentTemplate extends TemplateModel
{
    /** @use HasBuilder<TemplateBuilder<DocumentTemplate>> */
    use HasBuilder;

    /** @use HasFactory<DocumentTemplateFactory> */
    use HasFactory;

    protected function activityLogName(): string
    {
        return 'document-template';
    }

    protected static function newFactory(): DocumentTemplateFactory
    {
        return DocumentTemplateFactory::new();
    }
}
