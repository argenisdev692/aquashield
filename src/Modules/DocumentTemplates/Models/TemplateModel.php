<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use LogicException;
use Modules\DocumentTemplates\Enums\TemplateField;
use Modules\DocumentTemplates\Queries\TemplateBuilder;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * What a general and an alliance template have in common: public uuid, one
 * private file, soft delete and an audit trail.
 *
 * @property int $id
 * @property string $uuid
 * @property int|null $uploaded_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User|null $uploader
 */
abstract class TemplateModel extends Model
{
    use HasUuids, LogsActivity, SoftDeletes;

    /** Appended to every shared column name by a table that suffixes them. */
    protected const string COLUMN_SUFFIX = '';

    /** @var list<string> */
    protected $hidden = ['id', 'uploaded_by'];

    public static function column(TemplateField $field): string
    {
        return $field->value.static::COLUMN_SUFFIX;
    }

    /** @return list<string> eager loads, with named columns, of list and detail screens */
    public static function listRelations(): array
    {
        return ['uploader:id,uuid,first_name,last_name'];
    }

    /**
     * A query typed as the template builder, for code that does not know which
     * of the two models it holds.
     *
     * @return TemplateBuilder<TemplateModel>
     */
    public function newTemplateQuery(): TemplateBuilder
    {
        $query = $this->newQuery();

        if (! $query instanceof TemplateBuilder) {
            throw new LogicException(static::class.' must declare TemplateBuilder as its Eloquent builder.');
        }

        return $query;
    }

    public function templateName(): string
    {
        return (string) $this->field(TemplateField::Name);
    }

    public function templateDescription(): ?string
    {
        return $this->field(TemplateField::Description);
    }

    public function templateType(): string
    {
        return (string) $this->field(TemplateField::Type);
    }

    /** The object key. It never leaves the server. */
    public function path(): string
    {
        return (string) $this->field(TemplateField::Path);
    }

    /**
     * Copies the validated descriptive fields that are present. The path is
     * server-owned and set on its own.
     *
     * @param array<string, mixed> $input keyed by wire name
     */
    public function fillFields(array $input): void
    {
        foreach ([TemplateField::Name, TemplateField::Description, TemplateField::Type] as $field) {
            if (array_key_exists($field->value, $input)) {
                $this->setAttribute(static::column($field), $input[$field->value]);
            }
        }
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * Audit metadata, not row ownership. A deactivated uploader keeps its name.
     *
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            // The path is not fillable but a replaced file must show in the trail.
            ->logOnly([...$this->getFillable(), static::column(TemplateField::Path)])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName($this->activityLogName());
    }

    abstract protected function activityLogName(): string;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'uploaded_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    private function field(TemplateField $field): ?string
    {
        $value = $this->getAttribute(static::column($field));

        return is_string($value) ? $value : null;
    }
}
