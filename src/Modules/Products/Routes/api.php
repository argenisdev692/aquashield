<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Products\Http\Controllers\Api\ProductController;
use Shared\Domain\Enums\Permission;

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('products')
    ->name('api.products.')
    ->group(function (): void {
        Route::get('/', [ProductController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyProduct->value)
            ->name('index');

        // Anyone who lists or writes products needs the category options.
        Route::get('/categories', [ProductController::class, 'categories'])
            ->middleware('permission:'.Permission::ViewAnyProduct->value.'|'.Permission::CreateProduct->value.'|'.Permission::UpdateProduct->value)
            ->name('categories');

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

        Route::put('/{uuid}', [ProductController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateProduct->value)
            ->name('update');

        Route::patch('/{uuid}', [ProductController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateProduct->value)
            ->name('patch');

        Route::delete('/{uuid}', [ProductController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteProduct->value)
            ->name('destroy');

        Route::post('/{uuid}/restore', [ProductController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreProduct->value)
            ->name('restore');
    });
