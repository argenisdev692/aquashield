<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Portfolios\Http\Controllers\PortfolioController;
use Modules\Portfolios\Http\Controllers\PortfolioImageController;
use Modules\Portfolios\Http\Controllers\ProjectTypeController;
use Shared\Domain\Enums\Permission;

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('project-types')
    ->name('project-types.')
    ->group(function (): void {
        Route::get('/', [ProjectTypeController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyProjectType->value)
            ->name('index');

        Route::get('/create', [ProjectTypeController::class, 'create'])
            ->middleware('permission:'.Permission::CreateProjectType->value)
            ->name('create');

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

        Route::get('/{uuid}/edit', [ProjectTypeController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateProjectType->value)
            ->name('edit');

        Route::put('/{uuid}', [ProjectTypeController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdateProjectType->value)
            ->name('update');

        Route::delete('/{uuid}', [ProjectTypeController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeleteProjectType->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [ProjectTypeController::class, 'restore'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::RestoreProjectType->value)
            ->name('restore');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('portfolios')
    ->name('portfolios.')
    ->group(function (): void {
        Route::get('/', [PortfolioController::class, 'index'])
            ->middleware('permission:'.Permission::ViewAnyPortfolio->value)
            ->name('index');

        Route::get('/create', [PortfolioController::class, 'create'])
            ->middleware('permission:'.Permission::CreatePortfolio->value)
            ->name('create');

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

        Route::get('/{uuid}/edit', [PortfolioController::class, 'edit'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdatePortfolio->value)
            ->name('edit');

        Route::put('/{uuid}', [PortfolioController::class, 'update'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::UpdatePortfolio->value)
            ->name('update');

        Route::delete('/{uuid}', [PortfolioController::class, 'destroy'])
            ->whereUuid('uuid')
            ->middleware('permission:'.Permission::DeletePortfolio->value)
            ->name('destroy');

        Route::patch('/{uuid}/restore', [PortfolioController::class, 'restore'])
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
