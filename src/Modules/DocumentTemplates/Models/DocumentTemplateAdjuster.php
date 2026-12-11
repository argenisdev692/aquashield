<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Models;

use App\Models\User;
use Database\Factories\DocumentTemplateAdjusterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\DocumentTemplates\Queries\TemplateBuilder;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A template that belongs to one public adjuster, who may only view and
 * download it.
 *
 * @property string $template_name_adjuster
 * @property string|null $template_description_adjuster
 * @property string $template_type_adjuster
 * @property string $template_path_adjuster
 * @property int $public_adjuster_id
 * @property-read User $publicAdjuster
 *
 * @mixin \Eloquent
 */
#[Table('document_template_adjusters')]
#[Fillable(['template_name_adjuster', 'template_description_adjuster', 'template_type_adjuster'])]
#[UseEloquentBuilder(TemplateBuilder::class)]
final class DocumentTemplateAdjuster extends TemplateModel
{
    /** @use HasBuilder<TemplateBuilder<DocumentTemplateAdjuster>> */
    use HasBuilder;

    /** @use HasFactory<DocumentTemplateAdjusterFactory> */
    use HasFactory;

    protected const string COLUMN_SUFFIX = '_adjuster';

    /** @var list<string> */
    protected $hidden = ['id', 'uploaded_by', 'public_adjuster_id'];

    /** @return list<string> */
    public static function listRelations(): array
    {
        return [...parent::listRelations(), 'publicAdjuster:id,uuid,first_name,last_name'];
    }

    /**
     * The owner. A deactivated adjuster keeps its name on the record.
     *
     * @return BelongsTo<User, $this>
     */
    public function publicAdjuster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'public_adjuster_id')->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        $options = parent::getActivitylogOptions();

        // Server-assigned, so not fillable, but a change of owner is audited.
        return $options->logOnly([...$options->logAttributes, 'public_adjuster_id']);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [...parent::casts(), 'public_adjuster_id' => 'integer'];
    }

    protected function activityLogName(): string
    {
        return 'document-template-adjuster';
    }

    protected static function newFactory(): DocumentTemplateAdjusterFactory
    {
        return DocumentTemplateAdjusterFactory::new();
    }
}
