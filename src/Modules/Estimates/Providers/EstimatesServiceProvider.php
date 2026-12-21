<?php

declare(strict_types=1);

namespace Modules\Estimates\Providers;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Claims\Models\Claim;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Models\EstimateItem;
use Modules\Products\Models\Product;

final class EstimatesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');

        Route::middleware('api')
            ->prefix('api')
            ->group(__DIR__.'/../Routes/api.php');

        $this->registerInverseRelations();
    }

    /** The other side of the estimate's foreign keys, without the owners importing this module. */
    private function registerInverseRelations(): void
    {
        foreach ([
            [Claim::class, 'estimates', Estimate::class, 'claim_id'],
            [Product::class, 'estimateItems', EstimateItem::class, 'product_id'],
            [User::class, 'createdEstimates', Estimate::class, 'created_by'],
            [User::class, 'decidedEstimates', Estimate::class, 'decided_by'],
        ] as [$model, $relation, $related, $foreignKey]) {
            $model::resolveRelationUsing($relation, static fn (Model $parent) => $parent->hasMany($related, $foreignKey));
        }
    }
}
