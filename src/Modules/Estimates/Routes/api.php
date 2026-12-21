<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Estimates\Http\Controllers\Api\EstimateController;
use Modules\Estimates\Http\Controllers\Api\EstimateStatusController;
use Modules\Estimates\Http\Controllers\EstimateDocumentController;
use Modules\Estimates\Http\Controllers\EstimateExportController;
use Shared\Domain\Enums\Permission;

$can = static fn (Permission $permission): string => 'permission:'.$permission->value;

Route::middleware(['auth:sanctum', 'account.active', 'throttle:90,1,estimates'])
    ->prefix('estimates')
    ->name('api.estimates.')
    ->group(function () use ($can): void {
        Route::get('/', [EstimateController::class, 'index'])->middleware($can(Permission::ViewAnyEstimate))->name('index');
        Route::post('/', [EstimateController::class, 'store'])->middleware($can(Permission::CreateEstimate))->name('store');

        // Static segments before the dynamic `{uuid}` routes.
        Route::get('/export/{format}', EstimateExportController::class)
            ->whereIn('format', ['csv', 'xlsx', 'pdf'])
            ->middleware([$can(Permission::ExportEstimate), 'throttle:10,1,estimate-exports'])
            ->name('export');
        Route::post('/bulk-delete', [EstimateController::class, 'bulkDelete'])->middleware($can(Permission::BulkDeleteEstimate))->name('bulk-delete');
        Route::post('/bulk-restore', [EstimateController::class, 'bulkRestore'])->middleware($can(Permission::BulkRestoreEstimate))->name('bulk-restore');

        Route::whereUuid('uuid')->group(function () use ($can): void {
            Route::get('/{uuid}', [EstimateController::class, 'show'])->middleware($can(Permission::ViewEstimate))->name('show');
            Route::put('/{uuid}', [EstimateController::class, 'update'])->middleware($can(Permission::UpdateEstimate))->name('update');
            Route::delete('/{uuid}', [EstimateController::class, 'destroy'])->middleware($can(Permission::DeleteEstimate))->name('destroy');
            Route::post('/{uuid}/restore', [EstimateController::class, 'restore'])->middleware($can(Permission::RestoreEstimate))->name('restore');

            // Rendering a PDF is the expensive read, so it has its own budget.
            Route::get('/{uuid}/pdf', EstimateDocumentController::class)
                ->middleware([$can(Permission::ViewEstimate), 'throttle:20,1,estimate-pdf'])
                ->name('pdf');

            Route::post('/{uuid}/send', [EstimateStatusController::class, 'send'])->middleware($can(Permission::UpdateEstimate))->name('send');
            Route::post('/{uuid}/reopen', [EstimateStatusController::class, 'reopen'])->middleware($can(Permission::UpdateEstimate))->name('reopen');
            Route::post('/{uuid}/approve', [EstimateStatusController::class, 'approve'])->middleware($can(Permission::ApproveEstimate))->name('approve');
            Route::post('/{uuid}/reject', [EstimateStatusController::class, 'reject'])->middleware($can(Permission::ApproveEstimate))->name('reject');
        });
    });
