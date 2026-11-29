<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Blog\Http\Controllers\Api\BlogCategoryController;
use Modules\Blog\Http\Controllers\Api\BlogCategoryExportController;
use Modules\Blog\Http\Controllers\Api\PublicBlogCategoryController;
use Modules\Blog\Support\BlogCategoryPermissions;

Route::middleware('throttle:landing-public')
    ->prefix('public')
    ->name('api.public.blog-categories.')
    ->group(function (): void {
        Route::get('/blog-categories', [PublicBlogCategoryController::class, 'index'])
            ->name('index');

        Route::get('/blog-categories/{uuid}', [PublicBlogCategoryController::class, 'show'])
            ->whereUuid('uuid')
            ->name('show');
    });

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('blog-categories')
    ->name('api.blog-categories.')
    ->group(function (): void {
        Route::get('/', [BlogCategoryController::class, 'index'])
            ->middleware('permission:'.BlogCategoryPermissions::ViewAny)
            ->name('index');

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
            ->middleware([
                'permission:'.BlogCategoryPermissions::ViewAny,
                'permission:'.BlogCategoryPermissions::Export,
                'throttle:10,1',
            ])
            ->whereIn('format', ['csv', 'xlsx'])
            ->name('export');

        Route::get('/{uuid}', [BlogCategoryController::class, 'show'])
            ->middleware('permission:'.BlogCategoryPermissions::View)
            ->whereUuid('uuid')
            ->name('show');

        Route::put('/{uuid}', [BlogCategoryController::class, 'update'])
            ->middleware('permission:'.BlogCategoryPermissions::Update)
            ->whereUuid('uuid')
            ->name('update');

        Route::patch('/{uuid}', [BlogCategoryController::class, 'update'])
            ->middleware('permission:'.BlogCategoryPermissions::Update)
            ->whereUuid('uuid')
            ->name('patch');

        Route::delete('/{uuid}', [BlogCategoryController::class, 'destroy'])
            ->middleware('permission:'.BlogCategoryPermissions::Delete)
            ->whereUuid('uuid')
            ->name('destroy');

        Route::post('/{uuid}/restore', [BlogCategoryController::class, 'restore'])
            ->middleware('permission:'.BlogCategoryPermissions::Restore)
            ->whereUuid('uuid')
            ->name('restore');
    });
