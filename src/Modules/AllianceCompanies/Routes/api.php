<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\AllianceCompanies\Http\Controllers\Api\AllianceCompanyController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['auth:sanctum', 'account.active', 'throttle:90,1,catalog-availability'])
    ->prefix('alliance-companies')
    ->name('api.alliance-companies.')
    ->group(function (): void {
        Route::get('/availability', [AllianceCompanyController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateAllianceCompany->value.'|'.Permission::UpdateAllianceCompany->value)
            ->name('availability');
    });

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('alliance-companies')
    ->name('api.alliance-companies.')
    ->group(function (): void {
        Route::get('/', [AllianceCompanyController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyAllianceCompany->value)
            ->name('index');

        Route::post('/', [AllianceCompanyController::class, 'store'])
            ->middleware('permission:'.Permission::CreateAllianceCompany->value)
            ->name('store');

        Route::post('/bulk-delete', [AllianceCompanyController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteAllianceCompany->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [AllianceCompanyController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreAllianceCompany->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [AllianceCompanyController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewAllianceCompany->value)
            ->name('show');

        Route::put('/{uuid}', [AllianceCompanyController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateAllianceCompany->value)
            ->name('update');

        Route::patch('/{uuid}', [AllianceCompanyController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateAllianceCompany->value)
            ->name('patch');

        Route::delete('/{uuid}', [AllianceCompanyController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteAllianceCompany->value)
            ->name('destroy');

        Route::post('/{uuid}/restore', [AllianceCompanyController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreAllianceCompany->value)
            ->name('restore');
    });
