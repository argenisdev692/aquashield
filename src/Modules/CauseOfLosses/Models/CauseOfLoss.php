<?php

declare(strict_types=1);

namespace Modules\CauseOfLosses\Models;

use Database\Factories\CauseOfLossFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Shared\Domain\Enums\Severity;
use Shared\Infrastructure\Persistence\Catalog\CatalogBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * @property string $cause_loss_name
 * @property string|null $description
 * @property Severity $severity
 *
 * @mixin \Eloquent
 */
#[Table('cause_of_losses')]
#[Fillable(['cause_loss_name', 'description', 'severity'])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class CauseOfLoss extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<CauseOfLoss>> */
    use HasBuilder;

    /** @use HasFactory<CauseOfLossFactory> */
    use HasFactory;

    /** @var array<string, string> */
    protected $attributes = ['severity' => 'low'];

    public static function nameColumn(): string
    {
        return 'cause_loss_name';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['cause_loss_name', 'description'];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'severity' => Severity::class,
        ];
    }

    protected static function newFactory(): CauseOfLossFactory
    {
        return CauseOfLossFactory::new();
    }
}
