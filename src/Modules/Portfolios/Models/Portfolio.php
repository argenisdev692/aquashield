<?php

declare(strict_types=1);

namespace Modules\Portfolios\Models;

use App\Models\User;
use Database\Factories\PortfolioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Portfolios\Enums\PortfolioStatus;
use Modules\Portfolios\Queries\PortfolioBuilder;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A piece of finished work shown to customers: a title, a description and an
 * ordered gallery. Its images are owned by it: they are only added, removed and
 * reordered through the actions in this module, which hold the row lock.
 *
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string|null $description
 * @property PortfolioStatus $status
 * @property int|null $project_type_id
 * @property int|null $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read int|null $images_count
 * @property-read ProjectType|null $projectType
 * @property-read User|null $user
 * @property-read PortfolioImage|null $coverImage
 * @property-read Collection<int, PortfolioImage> $images
 *
 * @mixin \Eloquent
 */
#[Table('portfolios')]
#[Fillable(['title', 'description', 'status'])]
#[UseEloquentBuilder(PortfolioBuilder::class)]
final class Portfolio extends Model
{
    /** The gallery cap: it bounds the detail payload and the upload work of one request. */
    public const int MAX_IMAGES = 20;

    /** @use HasBuilder<PortfolioBuilder<Portfolio>> */
    use HasBuilder;

    /** @use HasFactory<PortfolioFactory> */
    use HasFactory;

    use HasUuids, LogsActivity, SoftDeletes;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'active'];

    /** @var list<string> */
    protected $hidden = ['id', 'user_id', 'project_type_id'];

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
     * A portfolio keeps naming its project type even if that type was deleted.
     *
     * @return BelongsTo<ProjectType, $this>
     */
    public function projectType(): BelongsTo
    {
        return $this->belongsTo(ProjectType::class)->withTrashed();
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

    /** @return HasMany<PortfolioImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(PortfolioImage::class)->orderBy('position')->orderBy('id');
    }

    /**
     * The first image of the gallery: the list shows it and nothing else.
     *
     * @return HasOne<PortfolioImage, $this>
     */
    public function coverImage(): HasOne
    {
        return $this->hasOne(PortfolioImage::class)->ofMany(['position' => 'min', 'id' => 'min']);
    }

    /**
     * Adds stored objects after the last image. Call it inside the transaction
     * that holds this row's lock, or two requests can both pass the cap.
     *
     * @param list<string> $paths object keys already written to storage
     */
    public function appendImages(array $paths): void
    {
        $next = $this->images()->reorder()->count();

        if ($next + count($paths) > self::MAX_IMAGES) {
            throw ValidationException::withMessages([
                'images' => 'A portfolio holds at most '.self::MAX_IMAGES.' images.',
            ]);
        }

        foreach ($paths as $offset => $path) {
            $this->images()->create(['path' => $path, 'position' => $next + $offset]);
        }
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            // The project type is server-assigned, so it is not fillable but is audited.
            ->logOnly([...$this->getFillable(), 'project_type_id'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('portfolio');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => PortfolioStatus::class,
            'project_type_id' => 'integer',
            'user_id' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): PortfolioFactory
    {
        return PortfolioFactory::new();
    }
}
