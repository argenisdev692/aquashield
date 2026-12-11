<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Models;

use App\Models\User;
use Database\Factories\EsxFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\EsxFiles\Queries\EsxFileBuilder;
use Shared\Domain\Enums\Permission;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One Xactimate estimate (.esx). Its uploader owns it; assigned public
 * adjusters may read it.
 *
 * @mixin \Eloquent
 */
#[Table('files_esxes')]
#[Fillable(['file_name'])]
#[UseEloquentBuilder(EsxFileBuilder::class)]
final class EsxFile extends Model
{
    /** @use HasBuilder<EsxFileBuilder> */
    use HasBuilder;

    /** @use HasFactory<EsxFileFactory> */
    use HasFactory;

    use HasUuids, LogsActivity, SoftDeletes;

    /** @var list<string> */
    protected $hidden = ['id', 'file_path', 'uploaded_by'];

    /**
     * The only definition of who is limited to their own files: everybody
     * without MANAGE_ALL. By permission, never by role.
     *
     * @return int|null the only owner the user may act on, null for no limit
     */
    public static function restrictedOwnerId(User $actor): ?int
    {
        return $actor->can(Permission::ManageAllEsxFile->value) ? null : (int) $actor->id;
    }

    /** May rename, replace, delete and restore it. Ownership never changes. */
    public function isManageableBy(User $actor): bool
    {
        $ownerId = self::restrictedOwnerId($actor);

        return $ownerId === null || $this->uploaded_by === $ownerId;
    }

    /** A reader it was shared with must not learn who else has it. */
    public function assigneesVisibleTo(User $actor): bool
    {
        return $this->isManageableBy($actor) || $actor->can(Permission::AssignEsxFile->value);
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

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    /**
     * A deactivated adjuster stays listed, so nobody is unassigned by accident.
     *
     * @return BelongsToMany<User, $this>
     */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'file_assignment_esxes', 'file_id', 'public_adjuster_id')
            ->withPivot('assigned_by')
            ->withTimestamps()
            ->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['file_name', 'file_path', 'file_size', 'uploaded_by'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('esx-files');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'uploaded_by' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): EsxFileFactory
    {
        return EsxFileFactory::new();
    }
}
