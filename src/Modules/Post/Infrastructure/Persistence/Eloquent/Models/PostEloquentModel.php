<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Persistence\Eloquent\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Blog\Models\BlogCategory;
use Modules\Post\Application\DTOs\PostFilterData;
use Modules\Post\Domain\Enums\PostStatus;
use Modules\Post\Infrastructure\Persistence\Eloquent\Support\PostSearch;
use Shared\Domain\Ports\StoragePort;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Throwable;

/**
 * @property int $id
 * @property string $uuid
 * @property string $post_title
 * @property string $post_title_slug
 * @property string $post_content
 * @property string|null $post_excerpt
 * @property string|null $post_cover_image
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $meta_keywords
 * @property int $category_id
 * @property int|null $user_id
 * @property PostStatus $post_status
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $published_at
 * @property bool $is_ai_generated
 * @property string|null $ai_provider
 * @property Carbon|null $ai_generated_at
 * @property int|null $seo_score
 * @property int|null $eeat_score
 * @property int|null $human_writing_index
 * @property int|null $ai_detection_risk
 * @property array<string, mixed>|null $ai_scores
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string|null $cover_image_url
 * @property-read BlogCategory|null $category
 * @property-read User|null $user
 */
final class PostEloquentModel extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    use HasUuids;
    use LogsActivity;
    use SoftDeletes;

    protected $table = 'posts';

    protected $fillable = [
        'uuid', 'post_title', 'post_title_slug', 'post_content', 'post_excerpt', 'post_cover_image',
        'meta_title', 'meta_description', 'meta_keywords', 'category_id', 'user_id', 'post_status',
        'scheduled_at', 'published_at', 'is_ai_generated', 'ai_provider', 'ai_generated_at',
        'seo_score', 'eeat_score', 'human_writing_index', 'ai_detection_risk', 'ai_scores',
    ];

    protected $hidden = ['id', 'category_id', 'user_id'];

    protected $appends = ['cover_image_url'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<BlogCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'category_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @param Builder<PostEloquentModel> $query */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->whereHas('category', fn (Builder $categories): Builder => $categories->where('status', 'active'))
            ->where(function (Builder $query): void {
                $query->where('post_status', PostStatus::Published->value)
                    ->orWhere(function (Builder $scheduled): void {
                        $scheduled->where('post_status', PostStatus::Scheduled->value)
                            ->whereNotNull('scheduled_at')
                            ->where('scheduled_at', '<=', now());
                    });
            });
    }

    /** @param Builder<PostEloquentModel> $query */
    public function scopeApplyFilters(Builder $query, PostFilterData $filters): Builder
    {
        return $query
            ->when($filters->search !== null, fn (Builder $query): Builder => PostSearch::apply($query, $filters->search))
            ->when(in_array($filters->status, ['draft', 'published', 'scheduled'], true), fn (Builder $query): Builder => $query->where('post_status', $filters->status))
            ->when($filters->categoryUuid !== null, fn (Builder $query): Builder => $query->whereHas('category', fn (Builder $category): Builder => $category->where('uuid', $filters->categoryUuid)))
            ->when($filters->dateFrom !== null, fn (Builder $query): Builder => $query->where('created_at', '>=', CarbonImmutable::parse($filters->dateFrom)->startOfDay()))
            ->when($filters->dateTo !== null, fn (Builder $query): Builder => $query->where('created_at', '<=', CarbonImmutable::parse($filters->dateTo)->endOfDay()));
    }

    /** @return Attribute<string|null, never> */
    protected function coverImageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            $key = $this->post_cover_image;

            if ($key === null || $key === '') {
                return null;
            }

            if (str_starts_with($key, 'https://') || str_starts_with($key, 'http://')) {
                return $key;
            }

            try {
                return app(StoragePort::class)->publicUrl($key);
            } catch (Throwable) {
                return null;
            }
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'user_id' => 'integer',
            'post_status' => PostStatus::class,
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'is_ai_generated' => 'boolean',
            'ai_generated_at' => 'datetime',
            'seo_score' => 'integer',
            'eeat_score' => 'integer',
            'human_writing_index' => 'integer',
            'ai_detection_risk' => 'integer',
            'ai_scores' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['post_title', 'post_status', 'scheduled_at', 'published_at', 'category_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('post');
    }

    protected static function newFactory(): PostFactory
    {
        return PostFactory::new();
    }
}
