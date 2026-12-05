<?php

declare(strict_types=1);

namespace Modules\ClaimStatuses\Models;

use Database\Factories\ClaimStatusFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * @property string $claim_status_name
 * @property string|null $background_color
 *
 * @mixin \Eloquent
 */
#[Table('claim_status')]
#[Fillable(['claim_status_name', 'background_color'])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class ClaimStatus extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<ClaimStatus>> */
    use HasBuilder;

    /** @use HasFactory<ClaimStatusFactory> */
    use HasFactory;

    public static function nameColumn(): string
    {
        return 'claim_status_name';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['claim_status_name'];
    }

    protected static function newFactory(): ClaimStatusFactory
    {
        return ClaimStatusFactory::new();
    }
}
