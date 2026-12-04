<?php

declare(strict_types=1);

namespace Modules\TypeDamages\Models;

use Database\Factories\TypeDamageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Shared\Domain\Enums\Severity;
use Shared\Infrastructure\Persistence\Catalog\CatalogBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * @property string $type_damage_name
 * @property string|null $description
 * @property Severity $severity
 *
 * @mixin \Eloquent
 */
#[Table('type_damages')]
#[Fillable(['type_damage_name', 'description', 'severity'])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class TypeDamage extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<TypeDamage>> */
    use HasBuilder;

    /** @use HasFactory<TypeDamageFactory> */
    use HasFactory;

    /** @var array<string, string> */
    protected $attributes = ['severity' => 'low'];

    public static function nameColumn(): string
    {
        return 'type_damage_name';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['type_damage_name', 'description'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'severity' => Severity::class,
        ];
    }

    protected static function newFactory(): TypeDamageFactory
    {
        return TypeDamageFactory::new();
    }
}
