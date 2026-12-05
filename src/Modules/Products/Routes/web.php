<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Products\Http\Controllers\CategoryProductController;
use Modules\Products\Http\Controllers\ProductController;
use Shared\Domain\Enums\Permission;

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('products')
    ->name('products.')
    ->group(function (): void {
        Route::get('/', [ProductController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyProduct->value)
            ->name('index');

        Route::get('/create', [ProductController::class, 'create'])
            ->middleware('permission:'.Permission::CreateProduct->value)
            ->name('create');

        Route::post('/', [ProductController::class, 'store'])
            ->middleware('permission:'.Permission::CreateProduct->value)
            ->name('store');

        Route::post('/bulk-delete', [ProductController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteProduct->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [ProductController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreProduct->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [ProductController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewProduct->value)
            ->name('show');

        Route::get('/{uuid}/edit', [ProductController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateProduct->value)
            ->name('edit');

        Route::put('/{uuid}', [ProductController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateProduct->value)
            ->name('update');

        Route::delete('/{uuid}', [ProductController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteProduct->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [ProductController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreProduct->value)
            ->name('restore');
    });

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,catalog-availability'])
    ->prefix('category-products')
    ->name('category-products.')
    ->group(function (): void {
        Route::get('/availability', [CategoryProductController::class, 'availability'])
            ->middleware('permission:'.Permission::CreateCategoryProduct->value.'|'.Permission::UpdateCategoryProduct->value)
            ->name('availability');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('category-products')
    ->name('category-products.')
    ->group(function (): void {
        Route::get('/', [CategoryProductController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyCategoryProduct->value)
            ->name('index');

        Route::get('/create', [CategoryProductController::class, 'create'])
            ->middleware('permission:'.Permission::CreateCategoryProduct->value)
            ->name('create');

        Route::post('/', [CategoryProductController::class, 'store'])
            ->middleware('permission:'.Permission::CreateCategoryProduct->value)
            ->name('store');

        Route::post('/bulk-delete', [CategoryProductController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteCategoryProduct->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [CategoryProductController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreCategoryProduct->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [CategoryProductController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewCategoryProduct->value)
            ->name('show');

        Route::get('/{uuid}/edit', [CategoryProductController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateCategoryProduct->value)
            ->name('edit');

        Route::put('/{uuid}', [CategoryProductController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateCategoryProduct->value)
            ->name('update');

        Route::delete('/{uuid}', [CategoryProductController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteCategoryProduct->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [CategoryProductController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreCategoryProduct->value)
            ->name('restore');
    });
