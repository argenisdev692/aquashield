<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\InsuranceCompanies\Http\Controllers\InsuranceCompanyController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,catalog-availability'])
    ->prefix('insurance-companies')
    ->name('insurance-companies.')
    ->group(function (): void {
        Route::get('/availability', [InsuranceCompanyController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateInsuranceCompany->value.'|'.Permission::UpdateInsuranceCompany->value)
            ->name('availability');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('insurance-companies')
    ->name('insurance-companies.')
    ->group(function (): void {
        Route::get('/', [InsuranceCompanyController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyInsuranceCompany->value)
            ->name('index');

        Route::get('/create', [InsuranceCompanyController::class, 'create'])
            ->middleware('permission:'.Permission::CreateInsuranceCompany->value)
            ->name('create');

        Route::post('/', [InsuranceCompanyController::class, 'store'])
            ->middleware('permission:'.Permission::CreateInsuranceCompany->value)
            ->name('store');

        Route::post('/bulk-delete', [InsuranceCompanyController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteInsuranceCompany->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [InsuranceCompanyController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreInsuranceCompany->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [InsuranceCompanyController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewInsuranceCompany->value)
            ->name('show');

        Route::get('/{uuid}/edit', [InsuranceCompanyController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateInsuranceCompany->value)
            ->name('edit');

        Route::put('/{uuid}', [InsuranceCompanyController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateInsuranceCompany->value)
            ->name('update');

        Route::delete('/{uuid}', [InsuranceCompanyController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteInsuranceCompany->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [InsuranceCompanyController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreInsuranceCompany->value)
            ->name('restore');
    });
