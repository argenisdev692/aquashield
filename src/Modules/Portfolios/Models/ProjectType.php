<?php

declare(strict_types=1);

namespace Modules\Portfolios\Models;

use App\Models\User;
use Database\Factories\ProjectTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Portfolios\Queries\ProjectTypeBuilder;
use Modules\ServiceCategories\Models\ServiceCategory;
use Shared\Application\DTOs\SelectOptionData;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The kind of job a portfolio shows (water damage repair, mould removal), listed
 * under a service category. A title is unique within its category. Delete it
 * only through `DeleteProjectTypesAction`, which protects its portfolios.
 *
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string|null $description
 * @property int $service_category_id
 * @property int|null $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read ServiceCategory $serviceCategory
 * @property-read User|null $user
 *
 * @mixin \Eloquent
 */
#[Table('project_types')]
#[Fillable(['title', 'description'])]
#[UseEloquentBuilder(ProjectTypeBuilder::class)]
final class ProjectType extends Model
{
    /** @use HasBuilder<ProjectTypeBuilder<ProjectType>> */
    use HasBuilder;

    /** @use HasFactory<ProjectTypeFactory> */
    use HasFactory;

    use HasUuids, LogsActivity, SoftDeletes;

    /** @var list<string> */
    protected $hidden = ['id', 'user_id', 'service_category_id'];

    /**
     * Active project types for the portfolio form and its list filter. The
     * category is part of the label because a title may repeat across categories.
     *
     * @return list<SelectOptionData>
     */
    public static function options(): array
    {
        return array_values(self::query()
            ->with('serviceCategory:id,category')
            ->get(['id', 'uuid', 'title', 'service_category_id'])
            ->map(static fn (self $type): SelectOptionData => new SelectOptionData(
                $type->uuid,
                $type->serviceCategory->category.' — '.$type->title,
            ))
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all());
    }

    /**
     * Active service categories a project type can be listed under.
     *
     * @return list<SelectOptionData>
     */
    public static function serviceCategoryOptions(): array
    {
        return array_values(ServiceCategory::query()
            ->orderBy('category')
            ->get(['uuid', 'category'])
            ->map(static fn (ServiceCategory $category): SelectOptionData => new SelectOptionData(
                $category->uuid,
                $category->category,
            ))
            ->all());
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
     * A project type keeps naming its category even if that category was deleted.
     *
     * @return BelongsTo<ServiceCategory, $this>
     */
    public function serviceCategory(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class)->withTrashed();
    }

    /**
     * Who added the record. Audit metadata, not row ownership.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Portfolio, $this> */
    public function portfolios(): HasMany
    {
        return $this->hasMany(Portfolio::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            // The category is server-assigned, so it is not fillable but is audited.
            ->logOnly([...$this->getFillable(), 'service_category_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('project-type');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'service_category_id' => 'integer',
            'user_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): ProjectTypeFactory
    {
        return ProjectTypeFactory::new();
    }
}
