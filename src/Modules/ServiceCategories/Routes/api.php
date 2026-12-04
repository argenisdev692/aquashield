<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\ServiceCategories\Http\Controllers\Api\ServiceCategoryController;
use Shared\Domain\Enums\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['auth:sanctum', 'account.active', 'throttle:90,1,catalog-availability'])
    ->prefix('service-categories')
    ->name('api.service-categories.')
    ->group(function (): void {
        Route::get('/availability', [ServiceCategoryController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateServiceCategory->value.'|'.Permission::UpdateServiceCategory->value)
            ->name('availability');
    });

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('service-categories')
    ->name('api.service-categories.')
    ->group(function (): void {
        Route::get('/', [ServiceCategoryController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyServiceCategory->value)
            ->name('index');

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

        Route::put('/{uuid}', [ServiceCategoryController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateServiceCategory->value)
            ->name('update');

        Route::patch('/{uuid}', [ServiceCategoryController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateServiceCategory->value)
            ->name('patch');

        Route::delete('/{uuid}', [ServiceCategoryController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteServiceCategory->value)
            ->name('destroy');

        Route::post('/{uuid}/restore', [ServiceCategoryController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreServiceCategory->value)
            ->name('restore');
    });
