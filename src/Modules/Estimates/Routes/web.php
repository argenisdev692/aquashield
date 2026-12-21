<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Estimates\Http\Controllers\EstimateController;
use Modules\Estimates\Http\Controllers\EstimateDocumentController;
use Modules\Estimates\Http\Controllers\EstimateExportController;
use Modules\Estimates\Http\Controllers\EstimateOptionsController;
use Modules\Estimates\Http\Controllers\EstimateStatusController;
use Shared\Domain\Enums\Permission;

$can = static fn (Permission ...$permissions): string => 'permission:'.implode('|', array_map(
    static fn (Permission $permission): string => $permission->value,
    $permissions,
));

// Typing in a picker fires these, so they have their own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,estimate-options'])
    ->prefix('estimates/options')
    ->name('estimates.options.')
    ->group(function () use ($can): void {
        Route::get('/claims', [EstimateOptionsController::class, 'claims'])->middleware($can(Permission::CreateEstimate))->name('claims');
        Route::get('/products', [EstimateOptionsController::class, 'products'])
            ->middleware($can(Permission::CreateEstimate, Permission::UpdateEstimate))
            ->name('products');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,estimate-screens'])
    ->prefix('estimates')
    ->name('estimates.')
    ->group(function () use ($can): void {
        Route::get('/', [EstimateController::class, 'index'])->middleware($can(Permission::ViewAnyEstimate))->name('index');
        Route::get('/create', [EstimateController::class, 'create'])->middleware($can(Permission::CreateEstimate))->name('create');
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
            Route::get('/{uuid}/edit', [EstimateController::class, 'edit'])->middleware($can(Permission::UpdateEstimate))->name('edit');
            Route::put('/{uuid}', [EstimateController::class, 'update'])->middleware($can(Permission::UpdateEstimate))->name('update');
            Route::delete('/{uuid}', [EstimateController::class, 'destroy'])->middleware($can(Permission::DeleteEstimate))->name('destroy');
            Route::patch('/{uuid}/restore', [EstimateController::class, 'restore'])->middleware($can(Permission::RestoreEstimate))->name('restore');

            Route::get('/{uuid}/pdf', EstimateDocumentController::class)
                ->middleware([$can(Permission::ViewEstimate), 'throttle:20,1,estimate-pdf'])
                ->name('pdf');

            Route::post('/{uuid}/send', [EstimateStatusController::class, 'send'])->middleware($can(Permission::UpdateEstimate))->name('send');
            Route::post('/{uuid}/reopen', [EstimateStatusController::class, 'reopen'])->middleware($can(Permission::UpdateEstimate))->name('reopen');
            Route::post('/{uuid}/approve', [EstimateStatusController::class, 'approve'])->middleware($can(Permission::ApproveEstimate))->name('approve');
            Route::post('/{uuid}/reject', [EstimateStatusController::class, 'reject'])->middleware($can(Permission::ApproveEstimate))->name('reject');
        });
    });
