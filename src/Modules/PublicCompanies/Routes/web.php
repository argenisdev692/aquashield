<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\PublicCompanies\Http\Controllers\PublicCompanyController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,catalog-availability'])
    ->prefix('public-companies')
    ->name('public-companies.')
    ->group(function (): void {
        Route::get('/availability', [PublicCompanyController::class, 'availability'])
            ->middleware('permission:'.Permission::CreatePublicCompany->value.'|'.Permission::UpdatePublicCompany->value)
            ->name('availability');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('public-companies')
    ->name('public-companies.')
    ->group(function (): void {
        Route::get('/', [PublicCompanyController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyPublicCompany->value)
            ->name('index');

        Route::get('/create', [PublicCompanyController::class, 'create'])
            ->middleware('permission:'.Permission::CreatePublicCompany->value)
            ->name('create');

        Route::post('/', [PublicCompanyController::class, 'store'])
            ->middleware('permission:'.Permission::CreatePublicCompany->value)
            ->name('store');

        Route::post('/bulk-delete', [PublicCompanyController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeletePublicCompany->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [PublicCompanyController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestorePublicCompany->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [PublicCompanyController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewPublicCompany->value)
            ->name('show');

        Route::get('/{uuid}/edit', [PublicCompanyController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdatePublicCompany->value)
            ->name('edit');

        Route::put('/{uuid}', [PublicCompanyController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdatePublicCompany->value)
            ->name('update');

        Route::delete('/{uuid}', [PublicCompanyController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeletePublicCompany->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [PublicCompanyController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestorePublicCompany->value)
            ->name('restore');
    });
