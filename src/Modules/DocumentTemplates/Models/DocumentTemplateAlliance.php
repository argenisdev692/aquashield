<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Models;

use Database\Factories\DocumentTemplateAllianceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\DocumentTemplates\Queries\TemplateBuilder;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A template that belongs to one alliance company.
 *
 * @property string $template_name_alliance
 * @property string|null $template_description_alliance
 * @property string $template_type_alliance
 * @property string $template_path_alliance
 * @property int $alliance_company_id
 * @property-read AllianceCompany $allianceCompany
 *
 * @mixin \Eloquent
 */
#[Table('document_template_alliances')]
#[Fillable(['template_name_alliance', 'template_description_alliance', 'template_type_alliance'])]
#[UseEloquentBuilder(TemplateBuilder::class)]
final class DocumentTemplateAlliance extends TemplateModel
{
    /** @use HasBuilder<TemplateBuilder<DocumentTemplateAlliance>> */
    use HasBuilder;

    /** @use HasFactory<DocumentTemplateAllianceFactory> */
    use HasFactory;

    protected const string COLUMN_SUFFIX = '_alliance';

    /** @var list<string> */
    protected $hidden = ['id', 'uploaded_by', 'alliance_company_id'];

    /** @return list<string> */
    public static function listRelations(): array
    {
        return [...parent::listRelations(), 'allianceCompany:id,uuid,alliance_company_name'];
    }

    /**
     * A template keeps naming its company even if that company was deleted.
     *
     * @return BelongsTo<AllianceCompany, $this>
     */
    public function allianceCompany(): BelongsTo
    {
        return $this->belongsTo(AllianceCompany::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        $options = parent::getActivitylogOptions();

        // Server-assigned, so not fillable, but a reassignment is audited.
        return $options->logOnly([...$options->logAttributes, 'alliance_company_id']);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [...parent::casts(), 'alliance_company_id' => 'integer'];
    }

    protected function activityLogName(): string
    {
        return 'document-template-alliance';
    }

    protected static function newFactory(): DocumentTemplateAllianceFactory
    {
        return DocumentTemplateAllianceFactory::new();
    }
}
