<?php

declare(strict_types=1);

namespace Modules\Invoices\Providers;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Claims\Models\Claim;
use Modules\Estimates\Models\Estimate;
use Modules\Invoices\Models\Invoice;

final class InvoicesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');

        Route::middleware('api')
            ->prefix('api')
            ->group(__DIR__.'/../Routes/api.php');

        $this->registerInverseRelations();
    }

    /** The other side of the invoice's foreign keys, without the owners importing this module. */
    private function registerInverseRelations(): void
    {
        foreach ([
            [Claim::class, 'invoices', 'claim_id'],
            [Estimate::class, 'invoices', 'estimate_id'],
            [User::class, 'createdInvoices', 'created_by'],
        ] as [$model, $relation, $foreignKey]) {
            $model::resolveRelationUsing($relation, static fn (Model $parent) => $parent->hasMany(Invoice::class, $foreignKey));
        }
    }
}
