<?php

declare(strict_types=1);

namespace Modules\TaxDocuments\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\CompanyData\Models\CompanyData;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Policies\W9FormPolicy;

final class TaxDocumentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(W9Form::class, W9FormPolicy::class);

        // The company cannot be renamed here, so its payee follows its record.
        CompanyData::updated(static function (CompanyData $company): void {
            if ($company->wasChanged('company_name')) {
                $company->taxPayee()->first()?->update(['display_name' => $company->company_name]);
            }
        });

        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');

        Route::middleware('api')
            ->prefix('api')
            ->group(__DIR__.'/../Routes/api.php');
    }
}
