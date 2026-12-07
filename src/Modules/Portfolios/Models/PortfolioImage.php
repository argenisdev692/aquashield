<?php

declare(strict_types=1);

namespace Modules\Portfolios\Models;

use Database\Factories\PortfolioImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One image of a portfolio gallery. `path` is the object key on the storage
 * disk, never a URL. The row is deleted for good: the object goes with it.
 *
 * @property int $id
 * @property string $uuid
 * @property int $portfolio_id
 * @property string $path
 * @property int $position
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Portfolio $portfolio
 *
 * @mixin \Eloquent
 */
#[Table('portfolio_images')]
#[Fillable(['path', 'position'])]
final class PortfolioImage extends Model
{
    /** @use HasFactory<PortfolioImageFactory> */
    use HasFactory;

    use HasUuids, LogsActivity;

    /** @var list<string> */
    protected $hidden = ['id', 'portfolio_id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<Portfolio, $this> */
    public function portfolio(): BelongsTo
    {
        return $this->belongsTo(Portfolio::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly($this->getFillable())
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('portfolio-image');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'portfolio_id' => 'integer',
            'position' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): PortfolioImageFactory
    {
        return PortfolioImageFactory::new();
    }
}
