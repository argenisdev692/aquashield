<?php

declare(strict_types=1);

namespace Modules\Zones\Models;

use App\Models\User;
use Database\Factories\ZoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Zones\Enums\ZoneType;
use Shared\Infrastructure\Persistence\Catalog\CatalogBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * @property string $zone_name
 * @property ZoneType $zone_type
 * @property string|null $code
 * @property string|null $description
 * @property int|null $user_id
 * @property-read User|null $user
 *
 * @mixin \Eloquent
 */
#[Table('zones')]
#[Fillable(['zone_name', 'zone_type', 'code', 'description'])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class Zone extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<Zone>> */
    use HasBuilder;

    /** @use HasFactory<ZoneFactory> */
    use HasFactory;

    /** @var array<string, string> mirrors the column default */
    protected $attributes = ['zone_type' => 'interior'];

    public static function nameColumn(): string
    {
        return 'zone_name';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['zone_name', 'code', 'description'];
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
     * `code` is the second unique column, so a lost race on it is reported there.
     *
     * @param array<int, string> $columns
     * @return array<string, string>
     */
    protected function conflictMessages(array $columns): array
    {
        return in_array('code', $columns, true)
            ? ['code' => 'This code is already in use.']
            : parent::conflictMessages($columns);
    }

    /** @param CatalogBuilder<self> $query */
    #[Scope]
    protected function ofType(CatalogBuilder $query, ?ZoneType $type): void
    {
        if ($type !== null) {
            $query->where('zone_type', $type);
        }
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'zone_type' => ZoneType::class,
            'user_id' => 'integer',
        ];
    }

    protected static function newFactory(): ZoneFactory
    {
        return ZoneFactory::new();
    }
}
