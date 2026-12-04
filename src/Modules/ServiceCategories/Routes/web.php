<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ServiceCategories\Http\Controllers\ServiceCategoryController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,catalog-availability'])
    ->prefix('service-categories')
    ->name('service-categories.')
    ->group(function (): void {
        Route::get('/availability', [ServiceCategoryController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateServiceCategory->value.'|'.Permission::UpdateServiceCategory->value)
            ->name('availability');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('service-categories')
    ->name('service-categories.')
    ->group(function (): void {
        Route::get('/', [ServiceCategoryController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyServiceCategory->value)
            ->name('index');

        Route::get('/create', [ServiceCategoryController::class, 'create'])
            ->middleware('permission:'.Permission::CreateServiceCategory->value)
            ->name('create');

        Route::post('/', [ServiceCategoryController::class, 'store'])
            ->middleware('permission:'.Permission::CreateServiceCategory->value)
            ->name('store');

        Route::post('/bulk-delete', [ServiceCategoryController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteServiceCategory->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [ServiceCategoryController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreServiceCategory->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [ServiceCategoryController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewServiceCategory->value)
            ->name('show');

        Route::get('/{uuid}/edit', [ServiceCategoryController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateServiceCategory->value)
            ->name('edit');

        Route::put('/{uuid}', [ServiceCategoryController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateServiceCategory->value)
            ->name('update');

        Route::delete('/{uuid}', [ServiceCategoryController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteServiceCategory->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [ServiceCategoryController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreServiceCategory->value)
            ->name('restore');
    });
