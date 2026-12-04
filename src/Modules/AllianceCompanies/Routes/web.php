<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\AllianceCompanies\Http\Controllers\AllianceCompanyController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,catalog-availability'])
    ->prefix('alliance-companies')
    ->name('alliance-companies.')
    ->group(function (): void {
        Route::get('/availability', [AllianceCompanyController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateAllianceCompany->value.'|'.Permission::UpdateAllianceCompany->value)
            ->name('availability');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('alliance-companies')
    ->name('alliance-companies.')
    ->group(function (): void {
        Route::get('/', [AllianceCompanyController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyAllianceCompany->value)
            ->name('index');

        Route::get('/create', [AllianceCompanyController::class, 'create'])
            ->middleware('permission:'.Permission::CreateAllianceCompany->value)
            ->name('create');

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

        Route::get('/{uuid}/edit', [AllianceCompanyController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateAllianceCompany->value)
            ->name('edit');

        Route::put('/{uuid}', [AllianceCompanyController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateAllianceCompany->value)
            ->name('update');

        Route::delete('/{uuid}', [AllianceCompanyController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteAllianceCompany->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [AllianceCompanyController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreAllianceCompany->value)
            ->name('restore');
    });
