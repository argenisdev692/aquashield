<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Portfolios\Http\Controllers\Api\PortfolioController;
use Modules\Portfolios\Http\Controllers\Api\PortfolioImageController;
use Modules\Portfolios\Http\Controllers\Api\ProjectTypeController;
use Shared\Domain\Enums\Permission;

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('project-types')
    ->name('api.project-types.')
    ->group(function (): void {
        Route::get('/', [ProjectTypeController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyProjectType->value)
            ->name('index');

        // Anyone who lists or writes project types needs the category options.
        Route::get('/service-categories', [ProjectTypeController::class, 'serviceCategories'])
            ->middleware('permission:'.Permission::ViewAnyProjectType->value.'|'.Permission::CreateProjectType->value.'|'.Permission::UpdateProjectType->value)
            ->name('service-categories');

        Route::post('/', [ProjectTypeController::class, 'store'])
            ->middleware('permission:'.Permission::CreateProjectType->value)
            ->name('store');

        Route::post('/bulk-delete', [ProjectTypeController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeleteProjectType->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [ProjectTypeController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestoreProjectType->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [ProjectTypeController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewProjectType->value)
            ->name('show');

        Route::put('/{uuid}', [ProjectTypeController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateProjectType->value)
            ->name('update');

        Route::patch('/{uuid}', [ProjectTypeController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateProjectType->value)
            ->name('patch');

        Route::delete('/{uuid}', [ProjectTypeController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteProjectType->value)
            ->name('destroy');

        Route::post('/{uuid}/restore', [ProjectTypeController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreProjectType->value)
            ->name('restore');
    });

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('portfolios')
    ->name('api.portfolios.')
    ->group(function (): void {
        Route::get('/', [PortfolioController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyPortfolio->value)
            ->name('index');

        // Anyone who lists or writes portfolios needs the project type options.
        Route::get('/project-types', [PortfolioController::class, 'projectTypes'])
            ->middleware('permission:'.Permission::ViewAnyPortfolio->value.'|'.Permission::CreatePortfolio->value.'|'.Permission::UpdatePortfolio->value)
            ->name('project-types');

        // Uploads decode and re-encode images, so they share a tighter budget.
        Route::post('/', [PortfolioController::class, 'store'])
            ->middleware(['permission:'.Permission::CreatePortfolio->value, 'throttle:20,1,portfolio-uploads'])
            ->name('store');

        Route::post('/bulk-delete', [PortfolioController::class, 'bulkDelete'])
            ->middleware('permission:'.Permission::BulkDeletePortfolio->value)
            ->name('bulk-delete');

        Route::post('/bulk-restore', [PortfolioController::class, 'bulkRestore'])
            ->middleware('permission:'.Permission::BulkRestorePortfolio->value)
            ->name('bulk-restore');

        Route::get('/{uuid}', [PortfolioController::class, 'show'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::ViewPortfolio->value)
            ->name('show');

        Route::put('/{uuid}', [PortfolioController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdatePortfolio->value)
            ->name('update');

        Route::patch('/{uuid}', [PortfolioController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdatePortfolio->value)
            ->name('patch');

        Route::delete('/{uuid}', [PortfolioController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeletePortfolio->value)
            ->name('destroy');

        Route::post('/{uuid}/restore', [PortfolioController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestorePortfolio->value)
            ->name('restore');

        Route::post('/{uuid}/images', [PortfolioImageController::class, 'store'])
            ->whereUuid('uuid')
            ->middleware(['permission:'.Permission::UpdatePortfolio->value, 'throttle:20,1,portfolio-uploads'])
            ->name('images.store');

        Route::put('/{uuid}/images/order', [PortfolioImageController::class, 'reorder'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdatePortfolio->value)
            ->name('images.reorder');

        Route::delete('/{uuid}/images/{imageUuid}', [PortfolioImageController::class, 'destroy'])
            ->whereUuid(['uuid', 'imageUuid'])
            ->middleware('permission:'.Permission::UpdatePortfolio->value)
            ->name('images.destroy');
    });
