<?php

declare(strict_types=1);

namespace Modules\ServiceCategories\Models;

use App\Models\User;
use Database\Factories\ServiceCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Portfolios\Models\ProjectType;
use Shared\Infrastructure\Persistence\Catalog\CatalogBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * @property string $category
 * @property string|null $type
 * @property int|null $user_id
 * @property-read User|null $user
 * @property-read int|null $project_types_count
 *
 * @mixin \Eloquent
 */
#[Table('service_categories')]
#[Fillable(['category', 'type'])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class ServiceCategory extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<ServiceCategory>> */
    use HasBuilder;

    /** @use HasFactory<ServiceCategoryFactory> */
    use HasFactory;

    public static function nameColumn(): string
    {
        return 'category';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['category', 'type'];
    }

    /** @return list<string> */
    public static function listRelations(): array
    {
        return ['user:id,uuid,first_name,last_name'];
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

    /**
     * The project types listed under this category. Delete a category only
     * through `DeleteServiceCategoriesAction`, which protects them.
     *
     * @return HasMany<ProjectType, $this>
     */
    public function projectTypes(): HasMany
    {
        return $this->hasMany(ProjectType::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'user_id' => 'integer',
        ];
    }

    protected static function newFactory(): ServiceCategoryFactory
    {
        return ServiceCategoryFactory::new();
    }
}
