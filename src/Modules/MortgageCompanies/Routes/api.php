<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\MortgageCompanies\Http\Controllers\Api\MortgageCompanyController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['auth:sanctum', 'account.active', 'throttle:90,1,catalog-availability'])
    ->prefix('mortgage-companies')
    ->name('api.mortgage-companies.')
    ->group(function (): void {
        Route::get('/availability', [MortgageCompanyController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateMortgageCompany->value.'|'.Permission::UpdateMortgageCompany->value)
            ->name('availability');
    });

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('mortgage-companies')
    ->name('api.mortgage-companies.')
    ->group(function (): void {
        Route::get('/', [MortgageCompanyController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyMortgageCompany->value)
            ->name('index');

        Route::post('/', [MortgageCompanyController::class, 'store'])
            ->middleware('permission:'.Permission::CreateMortgageCompany->value)
            ->name('store');

        Route::post('/bulk-delete', [MortgageCompanyController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteMortgageCompany->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [MortgageCompanyController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreMortgageCompany->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [MortgageCompanyController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewMortgageCompany->value)
            ->name('show');

        Route::put('/{uuid}', [MortgageCompanyController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateMortgageCompany->value)
            ->name('update');

        Route::patch('/{uuid}', [MortgageCompanyController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateMortgageCompany->value)
            ->name('patch');

        Route::delete('/{uuid}', [MortgageCompanyController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteMortgageCompany->value)
            ->name('destroy');

        Route::post('/{uuid}/restore', [MortgageCompanyController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreMortgageCompany->value)
            ->name('restore');
    });
