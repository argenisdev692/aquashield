<?php

declare(strict_types=1);

namespace Shared\Infrastructure\Persistence\Catalog;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A reference catalogue record: public uuid, unique name, soft deleted and
 * audited on every change to its fillable columns.
 *
 * @property int $id
 * @property string $uuid
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
abstract class CatalogModel extends Model
{
    use HasUuids, LogsActivity, SoftDeletes;

    /** @var list<string> */
    protected $hidden = ['id', 'user_id'];

    /** The catalogue's natural key: unique and the default order. */
    abstract public static function nameColumn(): string;

    /** What a person calls the natural key, in messages. */
    public static function nameLabel(): string
    {
        return 'name';
    }

    /** @return list<string> columns the list search matches */
    abstract public static function searchColumns(): array;

    /** @return list<string> eager loads, with named columns, of list and detail screens */
    public static function listRelations(): array
    {
        return [];
    }

    /**
     * A query typed as the catalogue builder, for code that only knows the
     * model's class.
     *
     * @return CatalogBuilder<static>
     */
    public static function catalogQuery(): CatalogBuilder
    {
        $query = static::query();

        if (! $query instanceof CatalogBuilder) {
            throw new LogicException(static::class.' must declare CatalogBuilder as its Eloquent builder.');
        }

        return $query;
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
     * The row and its audit entry commit together or not at all (this relies on
     * the activity log buffer staying off). Validation checks the name first;
     * the unique index settles two simultaneous writes, reported as the same 422.
     *
     * @param array<string, mixed> $attributes validated input
     */
    public function saveUnique(array $attributes): void
    {
        try {
            // No retry attempts: after a rollback the model still believes it
            // was inserted, so a second pass would silently write nothing.
            $this->getConnection()->transaction(fn (): bool => $this->fill($attributes)->save());
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages($this->conflictMessages($exception->columns));
        }
    }

    /**
     * The 422 of a write that lost a race on a unique index. A catalogue with a
     * second unique column overrides this to name it.
     *
     * @param array<int, string> $columns columns of the violated index
     * @return array<string, string>
     */
    protected function conflictMessages(array $columns): array
    {
        return [static::nameColumn() => 'This '.static::nameLabel().' is already in use.'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            // The fillable list is the explicit allowlist: server-owned columns stay out.
            ->logOnly($this->getFillable())
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName(Str::kebab(class_basename($this)));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
