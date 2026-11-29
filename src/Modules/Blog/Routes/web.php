<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Blog\Http\Controllers\Api\BlogCategoryExportController;
use Modules\Blog\Http\Controllers\BlogCategoryController;
use Modules\Blog\Support\BlogCategoryPermissions;

/*
 * `loadRoutesFrom()` only includes this file; it does not add the web group.
 * Without `web` the session is missing and every route redirects to login.
 */
Route::middleware('web')->group(function (): void {
    Route::middleware(['auth', 'verified', 'throttle:60,1'])
        ->prefix('blog-categories')
        ->name('blog-categories.')
        ->group(function (): void {
            Route::get('/', [BlogCategoryController::class, 'index'])
                ->middleware('permission:'.BlogCategoryPermissions::ViewAny)
                ->name('index');

            // Static paths precede `{uuid}` so the UUID constraint cannot
            // swallow the create, bulk or export endpoints.
            Route::get('/create', [BlogCategoryController::class, 'create'])
                ->middleware('permission:'.BlogCategoryPermissions::Create)
                ->name('create');

            Route::post('/', [BlogCategoryController::class, 'store'])
                ->middleware('permission:'.BlogCategoryPermissions::Create)
                ->name('store');

            Route::post('/bulk-delete', [BlogCategoryController::class, 'bulkDelete'])
                ->middleware('permission:'.BlogCategoryPermissions::BulkDelete)
                ->name('bulk-delete');

            Route::post('/bulk-restore', [BlogCategoryController::class, 'bulkRestore'])
                ->middleware('permission:'.BlogCategoryPermissions::BulkRestore)
                ->name('bulk-restore');

            Route::get('/export/{format}', BlogCategoryExportController::class)
                ->whereIn('format', ['csv', 'xlsx'])
                ->middleware([
                    'permission:'.BlogCategoryPermissions::ViewAny,
                    'permission:'.BlogCategoryPermissions::Export,
                    'throttle:10,1',
                ])
                ->name('export');

            Route::get('/{uuid}', [BlogCategoryController::class, 'show'])
                ->whereUuid('uuid')
                ->middleware('permission:'.BlogCategoryPermissions::View)
                ->name('show');

            Route::get('/{uuid}/edit', [BlogCategoryController::class, 'edit'])
                ->whereUuid('uuid')
                ->middleware('permission:'.BlogCategoryPermissions::Update)
                ->name('edit');

            Route::put('/{uuid}', [BlogCategoryController::class, 'update'])
                ->whereUuid('uuid')
                ->middleware('permission:'.BlogCategoryPermissions::Update)
                ->name('update');

            Route::delete('/{uuid}', [BlogCategoryController::class, 'destroy'])
                ->whereUuid('uuid')
                ->middleware('permission:'.BlogCategoryPermissions::Delete)
                ->name('destroy');

            Route::patch('/{uuid}/restore', [BlogCategoryController::class, 'restore'])
                ->whereUuid('uuid')
                ->middleware('permission:'.BlogCategoryPermissions::Restore)
                ->name('restore');
        });
});
